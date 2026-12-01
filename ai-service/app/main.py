"""Application factory.

Run with:  uvicorn app.main:create_app --factory --host 127.0.0.1 --port 8001
"""

from __future__ import annotations

import logging
import re
import time
import uuid
from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

import anyio
from fastapi import APIRouter, Depends, FastAPI, Request
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import JSONResponse
from starlette.datastructures import Headers, MutableHeaders
from starlette.types import ASGIApp, Message, Receive, Scope, Send

from app import __version__
from app.auth import require_token
from app.config import Settings, load_settings
from app.engine import (
    DETECTOR_NAME,
    DISTANCE_METRIC,
    EMBEDDING_DIMENSIONS,
    RECOGNIZER_NAME,
    FaceEngine,
)
from app.imaging import ImageError, decode_image
from app.schemas import EmbeddingResponse, HealthResponse, ModelInfoResponse
from app.upload import read_image_upload

logger = logging.getLogger("ai_service")

_REQUEST_ID_PATTERN = re.compile(r"[A-Za-z0-9._-]{1,64}")

_MESSAGES = {
    "no_face": "No face was detected. Please upload a clear photo of your face.",
    "multiple_faces": (
        "More than one face was detected. Please upload a photo that shows only your face."
    ),
    "low_quality": (
        "The face is not clear enough. Please upload a sharp, well-lit, front-facing photo."
    ),
}


def _configure_logging() -> None:
    """Send this service's own log lines to stderr (uvicorn only sets up its own loggers)."""
    if logger.handlers:
        return
    handler = logging.StreamHandler()
    handler.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(name)s %(message)s"))
    logger.addHandler(handler)
    logger.setLevel(logging.INFO)
    logger.propagate = False


class RequestIdMiddleware:
    """Attach a request id to ``request.state`` and echo it as ``X-Request-ID``.

    A caller-supplied id is reused only if it is short and plain, so arbitrary
    header content can never reach the logs.
    """

    def __init__(self, app: ASGIApp) -> None:
        self.app = app

    async def __call__(self, scope: Scope, receive: Receive, send: Send) -> None:
        if scope["type"] != "http":
            await self.app(scope, receive, send)
            return

        supplied = Headers(scope=scope).get("x-request-id", "")
        request_id = supplied if _REQUEST_ID_PATTERN.fullmatch(supplied) else uuid.uuid4().hex
        scope.setdefault("state", {})["request_id"] = request_id

        async def send_with_request_id(message: Message) -> None:
            if message["type"] == "http.response.start":
                MutableHeaders(scope=message)["X-Request-ID"] = request_id
            await send(message)

        await self.app(scope, receive, send_with_request_id)


def _embed(
    engine: FaceEngine, settings: Settings, data: bytes
) -> tuple[EmbeddingResponse, dict[str, float]]:
    """Decode and analyse one upload. CPU-bound: runs in a worker thread."""

    def respond(
        error_code: str | None,
        message: str | None,
        face_count: int = 0,
        quality: float | None = None,
        embedding: list[float] | None = None,
    ) -> EmbeddingResponse:
        return EmbeddingResponse(
            success=error_code is None,
            face_detected=face_count > 0,
            face_count=face_count,
            embedding=embedding,
            model_version=settings.model_version,
            embedding_dimensions=EMBEDDING_DIMENSIONS,
            quality_score=quality,
            error_code=error_code,
            message=message,
        )

    started = time.perf_counter()
    try:
        image = decode_image(
            data,
            min_side=settings.min_image_side,
            max_side=settings.max_image_side,
            max_pixels=settings.max_image_pixels,
        )
    except ImageError as exc:
        decode_ms = (time.perf_counter() - started) * 1000.0
        return respond("invalid_image", exc.message), {"decode_ms": decode_ms}
    decode_ms = (time.perf_counter() - started) * 1000.0

    analysis = engine.analyze(image)
    timings = {
        "decode_ms": decode_ms,
        "detect_ms": analysis.detect_ms,
        "embed_ms": analysis.embed_ms,
    }
    response = respond(
        analysis.error_code,
        _MESSAGES[analysis.error_code] if analysis.error_code else None,
        face_count=analysis.face_count,
        quality=analysis.quality_score,
        embedding=analysis.embedding,
    )
    return response, timings


def create_app(settings: Settings | None = None) -> FastAPI:
    """Build the ASGI app. Raises ``ConfigurationError`` if misconfigured."""
    settings = settings or load_settings()
    _configure_logging()

    @asynccontextmanager
    async def lifespan(app: FastAPI) -> AsyncIterator[None]:
        # Loaded once; a missing or broken model aborts startup.
        app.state.engine = await run_in_threadpool(FaceEngine, settings)
        app.state.inference_limiter = anyio.CapacityLimiter(settings.inference_concurrency)
        logger.info("startup model_version=%s model_loaded=true", settings.model_version)
        try:
            yield
        finally:
            app.state.engine = None

    # Interactive docs and the OpenAPI schema are disabled: this is a private
    # service-to-service API and unauthenticated routes should reveal nothing.
    app = FastAPI(
        title="FaceMatch AI service",
        version=__version__,
        lifespan=lifespan,
        docs_url=None,
        redoc_url=None,
        openapi_url=None,
    )
    app.state.settings = settings
    app.state.engine = None
    app.add_middleware(RequestIdMiddleware)

    @app.get("/health", response_model=HealthResponse)
    async def health(request: Request) -> JSONResponse:
        loaded = request.app.state.engine is not None
        return JSONResponse(
            status_code=200 if loaded else 503,
            content={"status": "ok" if loaded else "unavailable", "model_loaded": loaded},
        )

    v1 = APIRouter(prefix="/v1", dependencies=[Depends(require_token)])

    @v1.get("/model", response_model=ModelInfoResponse)
    async def model_info() -> ModelInfoResponse:
        return ModelInfoResponse(
            model_version=settings.model_version,
            embedding_dimensions=EMBEDDING_DIMENSIONS,
            distance_metric=DISTANCE_METRIC,
            detector=DETECTOR_NAME,
            recognizer=RECOGNIZER_NAME,
        )

    @v1.post("/embeddings", response_model=EmbeddingResponse)
    async def create_embedding(request: Request) -> JSONResponse:
        started = time.perf_counter()
        request_id = request.state.request_id
        engine: FaceEngine | None = request.app.state.engine
        if engine is None:
            return JSONResponse(status_code=503, content={"detail": "Model is not loaded."})

        # Authentication has already run (router dependency); only now is the
        # body read, with a hard size cap and without touching the disk.
        data = await read_image_upload(request, settings.max_image_bytes)

        try:
            response, timings = await anyio.to_thread.run_sync(
                _embed, engine, settings, data, limiter=request.app.state.inference_limiter
            )
        except Exception as exc:  # noqa: BLE001 - last line of defence
            # Only the exception type is logged: no message, no locals, so no
            # image content or vector values can leak into the logs.
            logger.error(
                "embedding request_id=%s outcome=internal_error error_type=%s total_ms=%.1f",
                request_id,
                type(exc).__name__,
                (time.perf_counter() - started) * 1000.0,
            )
            return JSONResponse(status_code=500, content={"detail": "Internal error."})

        logger.info(
            "embedding request_id=%s outcome=%s face_count=%d %s total_ms=%.1f",
            request_id,
            response.error_code or "ok",
            response.face_count,
            " ".join(f"{name}={value:.1f}" for name, value in timings.items()),
            (time.perf_counter() - started) * 1000.0,
        )
        return JSONResponse(
            content=response.model_dump(mode="json"),
            headers={"Cache-Control": "no-store"},
        )

    app.include_router(v1)
    return app
