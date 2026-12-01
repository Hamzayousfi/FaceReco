"""Plain helpers shared by the test modules."""

from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np
from fastapi.testclient import TestClient

from app.config import Settings

SERVICE_ROOT = Path(__file__).resolve().parent.parent
MODEL_DIR = SERVICE_ROOT / "models"

TOKEN = "test-token-for-pytest"
AUTH = {"Authorization": f"Bearer {TOKEN}"}


def make_settings(**overrides) -> Settings:
    """Settings for tests: explicit values only, never a developer's .env file."""
    values = {"service_token": TOKEN, "model_dir": MODEL_DIR, "_env_file": None}
    values.update(overrides)
    return Settings(**values)


def encode(image: np.ndarray, extension: str = ".jpg", quality: int = 95) -> bytes:
    params: list[int] = []
    if extension in (".jpg", ".jpeg"):
        params = [cv2.IMWRITE_JPEG_QUALITY, quality]
    elif extension == ".webp":
        params = [cv2.IMWRITE_WEBP_QUALITY, quality]
    ok, buffer = cv2.imencode(extension, image, params)
    assert ok, f"could not encode test image as {extension}"
    return buffer.tobytes()


def post_image(
    client: TestClient,
    data: bytes,
    filename: str = "upload.jpg",
    content_type: str = "image/jpeg",
    headers: dict[str, str] | None = None,
):
    return client.post(
        "/v1/embeddings",
        files={"image": (filename, data, content_type)},
        headers=AUTH if headers is None else headers,
    )


def cosine(a: list[float], b: list[float]) -> float:
    va, vb = np.asarray(a, dtype=np.float64), np.asarray(b, dtype=np.float64)
    return float(va @ vb / (np.linalg.norm(va) * np.linalg.norm(vb)))
