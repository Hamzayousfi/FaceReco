"""Shared fixtures.

The suite runs against the real YuNet/SFace weights in ``models/`` (fetch them
with ``python scripts/download_models.py``).

Face photos are NOT committed to the repository. Two US-government portraits
that are widely redistributed as public-domain sample data are downloaded once
from pinned upstream tags into ``tests/.fixture-cache/`` (gitignored) and
verified by SHA-256:

* ``grace_hopper.jpg``  - official U.S. Navy portrait, from matplotlib's sample data
* ``astronaut.png``     - NASA portrait of Eileen Collins, from scikit-image's data

Tests that need them are skipped with an explicit reason when the files are
neither cached nor downloadable (e.g. offline on a fresh checkout).
"""

from __future__ import annotations

import hashlib
import urllib.request
from collections.abc import Iterator
from pathlib import Path

import cv2
import numpy as np
import pytest
from fastapi.testclient import TestClient

from app.engine import DETECTOR_FILENAME, RECOGNIZER_FILENAME
from app.main import create_app
from tests.helpers import MODEL_DIR, make_settings

FIXTURE_CACHE = Path(__file__).resolve().parent / ".fixture-cache"

FACE_SOURCES = {
    "grace_hopper.jpg": (
        "https://github.com/matplotlib/matplotlib/raw/v3.9.2/lib/matplotlib/"
        "mpl-data/sample_data/grace_hopper.jpg",
        "a8ca6d734765703b09728ab47fe59f473d93ae3967fc24c7c0288c3c7adb7130",
    ),
    "astronaut.png": (
        "https://github.com/scikit-image/scikit-image/raw/v0.24.0/skimage/data/astronaut.png",
        "88431cd9653ccd539741b555fb0a46b61558b301d4110412b5bc28b5e3ea6cb5",
    ),
}

# Square regions (x0, y0, x1, y1) around the face in each source image.
HOPPER_FACE_REGION = (100, 60, 440, 400)
ASTRONAUT_FACE_REGION = (133, 30, 313, 210)


# --------------------------------------------------------------------------- #
# App / client fixtures
# --------------------------------------------------------------------------- #
@pytest.fixture(scope="session")
def models_present() -> None:
    missing = [
        name for name in (DETECTOR_FILENAME, RECOGNIZER_FILENAME) if not (MODEL_DIR / name).is_file()
    ]
    if missing:
        pytest.fail(
            f"Model weights missing from {MODEL_DIR}: {missing}. "
            "Run `python scripts/download_models.py` first.",
            pytrace=False,
        )


@pytest.fixture(scope="session")
def client(models_present: None) -> Iterator[TestClient]:
    """Client for an app with default settings and the real models loaded."""
    with TestClient(create_app(make_settings())) as test_client:
        yield test_client


@pytest.fixture(scope="session")
def small_limits_client(models_present: None) -> Iterator[TestClient]:
    """Client for an app with tight byte / pixel limits, to exercise them cheaply."""
    settings = make_settings(max_image_bytes=200_000, max_image_pixels=500_000)
    with TestClient(create_app(settings)) as test_client:
        yield test_client


# --------------------------------------------------------------------------- #
# Face photo fixtures (downloaded once, hash-verified, cached)
# --------------------------------------------------------------------------- #
def _fetch_face(name: str) -> Path:
    url, expected = FACE_SOURCES[name]
    path = FIXTURE_CACHE / name
    if path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == expected:
        return path
    FIXTURE_CACHE.mkdir(parents=True, exist_ok=True)
    try:
        request = urllib.request.Request(url, headers={"User-Agent": "fixture-downloader"})
        with urllib.request.urlopen(request, timeout=60) as response:
            data = response.read()
    except OSError as exc:
        pytest.skip(f"face fixture {name} is not cached and could not be downloaded: {exc}")
    if hashlib.sha256(data).hexdigest() != expected:
        pytest.fail(f"face fixture {name} does not match its pinned SHA-256", pytrace=False)
    path.write_bytes(data)
    return path


def _load(path: Path) -> np.ndarray:
    image = cv2.imdecode(np.frombuffer(path.read_bytes(), dtype=np.uint8), cv2.IMREAD_COLOR)
    assert image is not None, f"could not decode {path.name}"
    return image


def _region(image: np.ndarray, box: tuple[int, int, int, int]) -> np.ndarray:
    x0, y0, x1, y1 = box
    return image[y0:y1, x0:x1].copy()


@pytest.fixture(scope="session")
def hopper() -> np.ndarray:
    """Portrait A, 512x600, one frontal face about 170x212 px."""
    return _load(_fetch_face("grace_hopper.jpg"))


@pytest.fixture(scope="session")
def astronaut() -> np.ndarray:
    """Portrait B, 512x512, one near-frontal face about 90x113 px."""
    return _load(_fetch_face("astronaut.png"))


@pytest.fixture(scope="session")
def hopper_face(hopper: np.ndarray) -> np.ndarray:
    """340x340 crop around face A."""
    return _region(hopper, HOPPER_FACE_REGION)


@pytest.fixture(scope="session")
def astronaut_face(astronaut: np.ndarray) -> np.ndarray:
    """Crop around face B, resized to 340x340 so both faces are about the same size."""
    crop = _region(astronaut, ASTRONAUT_FACE_REGION)
    return cv2.resize(crop, (340, 340), interpolation=cv2.INTER_CUBIC)


@pytest.fixture(scope="session")
def two_faces(hopper_face: np.ndarray, astronaut_face: np.ndarray) -> np.ndarray:
    """Two different faces of similar size, side by side (680x340)."""
    return np.hstack([hopper_face, astronaut_face])


@pytest.fixture(scope="session")
def dominant_face(hopper_face: np.ndarray, astronaut_face: np.ndarray) -> np.ndarray:
    """Face A large, face B at 30% scale (about 11x smaller in area) beside it."""
    small = cv2.resize(astronaut_face, (102, 102), interpolation=cv2.INTER_AREA)
    panel = np.full((340, 160, 3), 128, dtype=np.uint8)
    panel[119:221, 29:131] = small
    return np.hstack([hopper_face, panel])
