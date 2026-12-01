"""Response models. These define the wire contract used by the Laravel client."""

from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field

ErrorCode = Literal["invalid_image", "no_face", "multiple_faces", "low_quality"]


class HealthResponse(BaseModel):
    status: str
    model_loaded: bool


class ModelInfoResponse(BaseModel):
    model_config = {"protected_namespaces": ()}

    model_version: str
    embedding_dimensions: int
    distance_metric: Literal["cosine"]
    detector: str
    recognizer: str


class EmbeddingResponse(BaseModel):
    """Result of one embedding request. Every key is always present."""

    model_config = {"protected_namespaces": ()}

    success: bool
    face_detected: bool
    face_count: int = Field(ge=0)
    embedding: list[float] | None
    model_version: str
    embedding_dimensions: int
    quality_score: float | None = Field(ge=0.0, le=1.0)
    error_code: ErrorCode | None
    message: str | None
