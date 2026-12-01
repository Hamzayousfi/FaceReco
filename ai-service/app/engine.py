"""Face detection (YuNet), embedding (SFace) and the quality heuristic.

No demographic or other sensitive-attribute inference happens here or anywhere
else in the service: the only outputs are a face count, a quality score and an
identity embedding.
"""

from __future__ import annotations

import math
import threading
import time
from dataclasses import dataclass
from pathlib import Path

import cv2
import numpy as np

from app.config import Settings

DETECTOR_FILENAME = "face_detection_yunet_2023mar.onnx"
RECOGNIZER_FILENAME = "face_recognition_sface_2021dec.onnx"
DETECTOR_NAME = "yunet-2023mar"
RECOGNIZER_NAME = "sface-2021dec"
EMBEDDING_DIMENSIONS = 128
DISTANCE_METRIC = "cosine"

# YuNet is reliable for faces up to roughly 300-450 px and misses larger ones
# (measured with these weights: a face filling a 960 px or larger frame is not
# detected at all, and one filling a 640 px frame edge to edge is missed too).
# Detection therefore runs on a copy whose longer side is at most 640 px, and
# is retried at 320 px only when nothing was found, so that tight close-up
# portraits are still detected. Alignment and embedding always use the
# full-size image.
_DETECTION_LONG_SIDES = (640, 320)
_NMS_THRESHOLD = 0.3
_TOP_K = 5000

# Quality heuristic constants (see README, "Quality score").
QUALITY_TARGET_FACE_SIDE = 112.0  # px; SFace's input size
QUALITY_SHARPNESS_FULL = 200.0  # variance of Laplacian on the aligned crop


class ModelLoadError(RuntimeError):
    """The model weights are missing or could not be loaded."""


class InferenceError(RuntimeError):
    """The recognizer produced an unusable result."""


@dataclass(frozen=True, slots=True)
class FaceAnalysis:
    """Outcome of analysing one decoded image."""

    error_code: str | None  # None on success, else no_face / multiple_faces / low_quality
    face_count: int
    quality_score: float | None
    embedding: list[float] | None
    detect_ms: float
    embed_ms: float


def pose_score(landmarks: np.ndarray) -> float:
    """Frontal-ness in [0, 1] from eye/nose symmetry.

    The nose tip is projected onto the line through the two eyes. On a frontal
    face it lands midway between them (score 1); as the head turns it slides
    towards one eye (score 0 when it reaches or passes an eye). Working along
    the eye axis makes the measure independent of in-plane rotation.
    """
    right_eye, left_eye, nose = landmarks[0], landmarks[1], landmarks[2]
    axis = left_eye - right_eye
    squared_length = float(np.dot(axis, axis))
    if squared_length < 1e-6:
        return 0.0
    position = float(np.dot(nose - right_eye, axis)) / squared_length
    return float(min(1.0, max(0.0, 1.0 - abs(2.0 * position - 1.0))))


def sharpness_score(aligned_face: np.ndarray) -> float:
    """Variance of the Laplacian of the aligned 112x112 crop, scaled to [0, 1]."""
    gray = cv2.cvtColor(aligned_face, cv2.COLOR_BGR2GRAY)
    variance = float(cv2.Laplacian(gray, cv2.CV_64F).var())
    return min(1.0, variance / QUALITY_SHARPNESS_FULL)


def size_score(box_width: float, box_height: float) -> float:
    """Shorter side of the face box relative to the 112 px target, capped at 1."""
    return float(min(1.0, max(0.0, min(box_width, box_height)) / QUALITY_TARGET_FACE_SIDE))


def quality_score(face: np.ndarray, aligned_face: np.ndarray) -> float:
    """Heuristic quality in [0, 1]: confidence x size x sharpness x pose.

    ``face`` is one YuNet row: x, y, w, h, five (x, y) landmarks, score.
    A product is used so that a single bad factor (tiny, blurred or strongly
    turned face) is enough to pull the score down.
    """
    confidence = float(min(1.0, max(0.0, face[14])))
    score = (
        confidence
        * size_score(float(face[2]), float(face[3]))
        * sharpness_score(aligned_face)
        * pose_score(face[4:14].reshape(5, 2).astype(np.float64))
    )
    if not math.isfinite(score):
        return 0.0
    return round(min(1.0, max(0.0, score)), 4)


class FaceEngine:
    """Owns the OpenCV models. Create once at startup; safe to share across threads."""

    def __init__(self, settings: Settings) -> None:
        self._min_quality = settings.min_quality_score
        self._dominant_ratio = settings.dominant_face_ratio
        # cv2 detector/recognizer objects keep per-call state (input size, DNN
        # buffers) and are not documented as thread-safe: serialise access.
        self._lock = threading.Lock()

        model_dir = Path(settings.model_dir)
        detector_path = model_dir / DETECTOR_FILENAME
        recognizer_path = model_dir / RECOGNIZER_FILENAME
        for path in (detector_path, recognizer_path):
            if not path.is_file():
                raise ModelLoadError(
                    f"Model file not found: {path}. Run `python scripts/download_models.py`."
                )
        try:
            self._detector = cv2.FaceDetectorYN.create(
                str(detector_path),
                "",
                (320, 320),
                settings.detection_score_threshold,
                _NMS_THRESHOLD,
                _TOP_K,
            )
            self._recognizer = cv2.FaceRecognizerSF.create(str(recognizer_path), "")
            self._warm_up()
        except cv2.error as exc:
            raise ModelLoadError(f"Could not load the face models from {model_dir}.") from exc

    def _warm_up(self) -> None:
        """Run both networks once so the first real request pays no setup cost.

        Also proves at startup that the weights are usable and that the
        recognizer emits vectors of the advertised size. Outputs are discarded.
        """
        blank = np.zeros((320, 320, 3), dtype=np.uint8)
        self._detector.setInputSize((320, 320))
        self._detector.detect(blank)
        feature = self._recognizer.feature(np.zeros((112, 112, 3), dtype=np.uint8))
        if feature.size != EMBEDDING_DIMENSIONS:
            raise ModelLoadError(
                f"Recognizer returned {feature.size} dimensions, expected {EMBEDDING_DIMENSIONS}."
            )

    def _detect(self, image: np.ndarray) -> np.ndarray:
        """Return an (N, 15) array of faces in ``image`` coordinates, N >= 0.

        Must be called with the lock held.
        """
        height, width = image.shape[:2]
        longer = max(height, width)
        tried: set[tuple[int, int]] = set()
        for target in _DETECTION_LONG_SIDES:
            scale = min(1.0, target / longer)
            size = (max(1, round(width * scale)), max(1, round(height * scale)))
            if size in tried:
                continue
            tried.add(size)
            if size == (width, height):
                resized = image
            else:
                resized = cv2.resize(image, size, interpolation=cv2.INTER_AREA)
            self._detector.setInputSize(size)
            _, faces = self._detector.detect(resized)
            if faces is None or len(faces) == 0:
                continue
            faces = np.array(faces, dtype=np.float32, copy=True)
            # Map boxes and landmarks back to full-image coordinates.
            faces[:, 0:14:2] *= width / size[0]
            faces[:, 1:14:2] *= height / size[1]
            return faces
        return np.empty((0, 15), dtype=np.float32)

    def analyze(self, image: np.ndarray) -> FaceAnalysis:
        """Detect, select, score and embed the face in a decoded BGR image."""
        with self._lock:
            started = time.perf_counter()
            faces = self._detect(image)
            detect_ms = (time.perf_counter() - started) * 1000.0

            face_count = int(len(faces))
            if face_count == 0:
                return FaceAnalysis("no_face", 0, None, None, detect_ms, 0.0)

            started = time.perf_counter()
            areas = faces[:, 2] * faces[:, 3]
            order = np.argsort(-areas, kind="stable")
            face = faces[order[0]]
            aligned = self._recognizer.alignCrop(image, face)
            quality = quality_score(face, aligned)

            if face_count > 1:
                largest, runner_up = float(areas[order[0]]), float(areas[order[1]])
                dominant = runner_up <= 0.0 or largest / runner_up >= self._dominant_ratio
                if not dominant:
                    embed_ms = (time.perf_counter() - started) * 1000.0
                    return FaceAnalysis(
                        "multiple_faces", face_count, quality, None, detect_ms, embed_ms
                    )

            if quality < self._min_quality:
                embed_ms = (time.perf_counter() - started) * 1000.0
                return FaceAnalysis("low_quality", face_count, quality, None, detect_ms, embed_ms)

            feature = np.array(self._recognizer.feature(aligned), dtype=np.float64).reshape(-1)
            embed_ms = (time.perf_counter() - started) * 1000.0

        norm = float(np.linalg.norm(feature))
        if feature.size != EMBEDDING_DIMENSIONS or not math.isfinite(norm) or norm <= 0.0:
            raise InferenceError("Recognizer returned an unusable feature vector.")
        embedding = (feature / norm).tolist()
        return FaceAnalysis(None, face_count, quality, embedding, detect_ms, embed_ms)
