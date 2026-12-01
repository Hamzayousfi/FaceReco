"""Unit tests for the quality heuristic and face selection."""

from __future__ import annotations

import threading

import cv2
import numpy as np
import pytest

from app.engine import FaceEngine, pose_score, quality_score, sharpness_score, size_score
from tests.helpers import make_settings


def _landmarks(nose_x: float) -> np.ndarray:
    """Eyes at x=40 and x=80 on a level line; nose at the given x."""
    return np.array([[40, 50], [80, 50], [nose_x, 70], [45, 90], [75, 90]], dtype=np.float64)


def test_pose_score_is_one_for_a_symmetric_face_and_falls_as_the_nose_shifts():
    assert pose_score(_landmarks(60)) == pytest.approx(1.0)
    assert pose_score(_landmarks(70)) == pytest.approx(0.5)
    assert pose_score(_landmarks(50)) == pytest.approx(0.5)
    assert pose_score(_landmarks(80)) == 0.0
    assert pose_score(_landmarks(95)) == 0.0  # nose outside the eyes: profile view


def test_pose_score_ignores_in_plane_rotation():
    upright = _landmarks(66)
    angle = np.deg2rad(25)
    rotation = np.array([[np.cos(angle), -np.sin(angle)], [np.sin(angle), np.cos(angle)]])
    assert pose_score(upright @ rotation.T) == pytest.approx(pose_score(upright))


def test_pose_score_handles_degenerate_landmarks():
    assert pose_score(np.zeros((5, 2))) == 0.0


def test_size_score():
    assert size_score(112, 150) == 1.0
    assert size_score(300, 300) == 1.0
    assert size_score(56, 200) == pytest.approx(0.5)
    assert size_score(0, 0) == 0.0


def test_sharpness_score_falls_with_blur():
    rng = np.random.default_rng(5)
    crisp = rng.integers(0, 256, (112, 112, 3), dtype=np.uint8)
    blurred = cv2.GaussianBlur(crisp, (0, 0), 4)
    flat = np.full((112, 112, 3), 127, dtype=np.uint8)
    assert sharpness_score(crisp) == 1.0
    assert 0.0 < sharpness_score(blurred) < 1.0
    assert sharpness_score(flat) == 0.0


def test_quality_score_is_the_product_of_its_factors():
    crisp = np.random.default_rng(5).integers(0, 256, (112, 112, 3), dtype=np.uint8)
    face = np.zeros(15, dtype=np.float32)
    face[2:4] = (56, 80)  # size factor 0.5
    face[4:14] = _landmarks(70).reshape(-1)  # pose factor 0.5
    face[14] = 0.9  # confidence
    assert quality_score(face, crisp) == pytest.approx(0.9 * 0.5 * 1.0 * 0.5, abs=1e-3)


@pytest.fixture(scope="module")
def engine(models_present) -> FaceEngine:
    return FaceEngine(make_settings())


def test_detected_boxes_are_in_full_image_coordinates(engine, hopper):
    # 2.5x upscale (1280x1500): detection runs on a 640 px copy and the boxes
    # and landmarks must be mapped back to the full-size image.
    big = cv2.resize(hopper, None, fx=2.5, fy=2.5, interpolation=cv2.INTER_CUBIC)
    with engine._lock:
        faces_small = engine._detect(hopper)
        faces_big = engine._detect(big)
    assert len(faces_small) == len(faces_big) == 1
    np.testing.assert_allclose(faces_big[0, :14], faces_small[0, :14] * 2.5, rtol=0.08, atol=12)


def test_dominance_threshold_is_configurable(models_present, two_faces, dominant_face):
    strict = FaceEngine(make_settings(dominant_face_ratio=50.0))
    assert strict.analyze(dominant_face).error_code == "multiple_faces"
    lenient = FaceEngine(make_settings(dominant_face_ratio=1.0))
    result = lenient.analyze(two_faces)
    assert result.error_code is None and result.face_count == 2


def test_min_quality_is_configurable(models_present, hopper):
    demanding = FaceEngine(make_settings(min_quality_score=1.0))
    result = demanding.analyze(hopper)
    assert result.error_code == "low_quality"
    assert result.embedding is None and result.quality_score is not None


def test_concurrent_calls_give_the_same_result(engine, hopper, astronaut):
    expected = {"hopper": engine.analyze(hopper).embedding, "astronaut": engine.analyze(astronaut).embedding}
    images = {"hopper": hopper, "astronaut": astronaut}
    mismatches: list[str] = []

    def worker(name: str) -> None:
        for _ in range(3):
            if engine.analyze(images[name]).embedding != expected[name]:
                mismatches.append(name)

    threads = [threading.Thread(target=worker, args=(name,)) for name in ("hopper", "astronaut") * 2]
    for thread in threads:
        thread.start()
    for thread in threads:
        thread.join()
    assert mismatches == []
