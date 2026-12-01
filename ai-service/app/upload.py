"""Bounded, memory-only reading of the multipart ``image`` upload.

FastAPI's ``UploadFile`` parameters are parsed before dependencies run and
spool anything over 1 MiB to a temporary file. This service must authenticate
before touching the body, cap its size while streaming, and never write an
upload to disk, so the request body is read here explicitly.
"""

from __future__ import annotations

from collections.abc import AsyncGenerator

from fastapi import HTTPException, Request
from fastapi.exceptions import RequestValidationError
from starlette.datastructures import UploadFile
from starlette.formparsers import MultiPartException, MultiPartParser

IMAGE_FIELD = "image"
# Room for the multipart boundary lines and part headers around the file.
MULTIPART_OVERHEAD_BYTES = 64 * 1024
_MAX_EXTRA_FIELDS = 8
_MAX_FIELD_BYTES = 4 * 1024


def _too_large() -> HTTPException:
    return HTTPException(status_code=413, detail="Request body too large.")


def _missing_image() -> RequestValidationError:
    # Same shape FastAPI produces for a missing required form field.
    return RequestValidationError(
        [{"type": "missing", "loc": ("body", IMAGE_FIELD), "msg": "Field required", "input": None}]
    )


async def read_image_upload(request: Request, max_image_bytes: int) -> bytes:
    """Return the bytes of the ``image`` file field.

    Raises 413 if the body or the image exceeds the limit, 422 if the field is
    missing or is not a file, and 400 if the multipart body is malformed.
    """
    body_limit = max_image_bytes + MULTIPART_OVERHEAD_BYTES

    declared_length = request.headers.get("content-length")
    if declared_length is not None:
        try:
            if int(declared_length) > body_limit:
                raise _too_large()  # rejected without reading the body
        except ValueError:
            raise HTTPException(status_code=400, detail="Invalid Content-Length header.") from None

    content_type = request.headers.get("content-type", "")
    if not content_type.lower().startswith("multipart/form-data"):
        raise _missing_image()

    async def bounded_stream() -> AsyncGenerator[bytes, None]:
        received = 0
        async for chunk in request.stream():
            received += len(chunk)
            if received > body_limit:
                raise _too_large()
            yield chunk

    parser = MultiPartParser(
        request.headers,
        bounded_stream(),
        max_files=1,
        max_fields=_MAX_EXTRA_FIELDS,
        max_part_size=_MAX_FIELD_BYTES,
    )
    # The parser buffers file parts in a SpooledTemporaryFile that rolls over
    # to disk above this size. The whole body is capped at ``body_limit``, so
    # with this setting the upload always stays in memory.
    parser.spool_max_size = body_limit

    try:
        form = await parser.parse()
    except MultiPartException as exc:
        raise HTTPException(status_code=400, detail=exc.message) from None

    try:
        upload = form.get(IMAGE_FIELD)
        if not isinstance(upload, UploadFile):
            raise _missing_image()
        data = await upload.read()
    finally:
        await form.close()

    if len(data) > max_image_bytes:
        raise _too_large()
    return data
