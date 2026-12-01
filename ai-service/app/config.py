"""Runtime configuration, read from ``AI_*`` environment variables."""

from __future__ import annotations

from pathlib import Path
from typing import Any

from pydantic import Field, SecretStr, ValidationError, field_validator, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict

DEFAULT_MODEL_VERSION = "sface-2021dec+yunet-2023mar"


class ConfigurationError(RuntimeError):
    """The service is misconfigured and must not start."""


class Settings(BaseSettings):
    model_config = SettingsConfigDict(
        env_prefix="AI_",
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
        protected_namespaces=(),
    )

    # Required. No default on purpose: the service fails closed without it.
    service_token: SecretStr

    model_dir: Path = Path("models")
    model_version: str = Field(default=DEFAULT_MODEL_VERSION, min_length=1, max_length=100)

    max_image_bytes: int = Field(default=10 * 1024 * 1024, gt=0)
    min_image_side: int = Field(default=160, ge=16)
    max_image_side: int = Field(default=1600, ge=16)
    # Decompression-bomb guard: checked against the dimensions declared in the
    # file header, before any pixel data is decoded.
    max_image_pixels: int = Field(default=40_000_000, gt=0)

    detection_score_threshold: float = Field(default=0.8, gt=0.0, lt=1.0)
    min_quality_score: float = Field(default=0.3, ge=0.0, le=1.0)
    dominant_face_ratio: float = Field(default=3.0, ge=1.0)

    # Upper bound on images being decoded / analysed at the same time.
    inference_concurrency: int = Field(default=2, ge=1, le=64)

    @field_validator("service_token")
    @classmethod
    def _token_must_not_be_blank(cls, value: SecretStr) -> SecretStr:
        token = value.get_secret_value().strip()
        if not token:
            raise ValueError("must not be empty")
        return SecretStr(token)

    @model_validator(mode="after")
    def _sides_must_be_ordered(self) -> "Settings":
        if self.max_image_side < self.min_image_side:
            raise ValueError("AI_MAX_IMAGE_SIDE must be >= AI_MIN_IMAGE_SIDE")
        return self


def load_settings(**overrides: Any) -> Settings:
    """Build settings from the environment, or raise ``ConfigurationError``.

    The error message names the offending variables but never echoes their
    values, so a mistyped token cannot end up in a log.
    """
    try:
        return Settings(**overrides)
    except ValidationError as exc:
        problems = []
        for error in exc.errors(include_input=False, include_url=False):
            location = ".".join(str(part) for part in error["loc"])
            name = f"AI_{location.upper()}" if location else "settings"
            problems.append(f"{name}: {error['msg']}")
        raise ConfigurationError(
            "Invalid AI service configuration, refusing to start. " + "; ".join(problems)
        ) from None
