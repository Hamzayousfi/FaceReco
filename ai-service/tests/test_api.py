"""End-to-end tests through the HTTP API, using the real models."""

from __future__ import annotations

import logging
import math
import tempfile

import cv2
import numpy as np
import pytest

from tests.helpers import AUTH, TOKEN, cosine, encode, post_image

RESPONSE_KEYS = {
    "success",
    "face_detected",
    "face_count",
    "embedding",
    "model_version",
    "embedding_dimensions",
    "quality_score",
    "error_code",
    "message",
}
DEFAULT_MODEL_VERSION = "sface-2021dec+yunet-2023mar"


def assert_failure(response, error_code: str) -> dict:
    """Common shape of every 200 / success:false outcome."""
    assert response.status_code == 200
    body = response.json()
    assert set(body) == RESPONSE_KEYS
    assert body["success"] is False
    assert body["embedding"] is None
    assert body["error_code"] == error_code
    assert isinstance(body["message"], str) and body["message"]
    assert body["model_version"] == DEFAULT_MODEL_VERSION
    assert body["embedding_dimensions"] == 128
    return body


def assert_success(response) -> dict:
    assert response.status_code == 200
    body = response.json()
    assert set(body) == RESPONSE_KEYS
    assert body["success"] is True
    assert body["face_detected"] is True
    assert body["face_count"] >= 1
    assert body["error_code"] is None
    assert body["message"] is None
    assert body["model_version"] == DEFAULT_MODEL_VERSION
    assert body["embedding_dimensions"] == 128
    embedding = body["embedding"]
    assert isinstance(embedding, list) and len(embedding) == 128
    assert all(isinstance(v, float) and math.isfinite(v) for v in embedding)
    assert math.isclose(float(np.linalg.norm(embedding)), 1.0, abs_tol=1e-6)
    assert isinstance(body["quality_score"], float)
    assert 0.0 <= body["quality_score"] <= 1.0
    return body


# --------------------------------------------------------------------------- #
# Health / model info / auth
# --------------------------------------------------------------------------- #
def test_health_needs_no_auth_and_reveals_nothing_else(client):
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json() == {"status": "ok", "model_loaded": True}


def test_docs_and_schema_are_not_exposed(client):
    for path in ("/docs", "/redoc", "/openapi.json"):
        assert client.get(path).status_code == 404


def test_model_info(client):
    response = client.get("/v1/model", headers=AUTH)
    assert response.status_code == 200
    assert response.json() == {
        "model_version": DEFAULT_MODEL_VERSION,
        "embedding_dimensions": 128,
        "distance_metric": "cosine",
        "detector": "yunet-2023mar",
        "recognizer": "sface-2021dec",
    }


@pytest.mark.parametrize(
    "headers",
    [
        {},
        {"Authorization": "Bearer wrong-token"},
        {"Authorization": f"Bearer {TOKEN}x"},
        {"Authorization": f"Bearer {TOKEN[:-1]}"},
        {"Authorization": "Bearer "},
        {"Authorization": "Bearer"},
        {"Authorization": f"Basic {TOKEN}"},
        {"Authorization": TOKEN},
    ],
    ids=["missing", "wrong", "longer", "shorter", "empty", "scheme-only", "basic", "no-scheme"],
)
def test_v1_routes_reject_missing_or_wrong_token(client, headers):
    for response in (
        client.get("/v1/model", headers=headers),
        post_image(client, b"irrelevant", headers=headers),
    ):
        assert response.status_code == 401
        body = response.json()
        assert set(body) == {"detail"}
        assert isinstance(body["detail"], str) and body["detail"]
        assert TOKEN not in response.text


def test_correct_token_is_accepted(client):
    assert client.get("/v1/model", headers=AUTH).status_code == 200
    # The scheme name is case-insensitive (RFC 7235).
    assert client.get("/v1/model", headers={"Authorization": f"bearer {TOKEN}"}).status_code == 200


# --------------------------------------------------------------------------- #
# Request-level errors
# --------------------------------------------------------------------------- #
def test_missing_image_field_is_422(client):
    assert client.post("/v1/embeddings", headers=AUTH).status_code == 422

    wrong_name = client.post(
        "/v1/embeddings", headers=AUTH, files={"photo": ("a.jpg", b"abc", "image/jpeg")}
    )
    assert wrong_name.status_code == 422
    assert wrong_name.json()["detail"][0]["loc"] == ["body", "image"]

    not_a_file = client.post("/v1/embeddings", headers=AUTH, data={"image": "just text"})
    assert not_a_file.status_code == 422

    json_body = client.post("/v1/embeddings", headers=AUTH, json={"image": "abc"})
    assert json_body.status_code == 422


def test_malformed_multipart_is_400(client):
    response = client.post(
        "/v1/embeddings",
        headers={**AUTH, "Content-Type": "multipart/form-data"},  # no boundary
        content=b"not multipart at all",
    )
    assert response.status_code == 400
    assert set(response.json()) == {"detail"}


def test_more_than_one_file_is_400(client):
    response = client.post(
        "/v1/embeddings",
        headers=AUTH,
        files=[
            ("image", ("a.jpg", b"abc", "image/jpeg")),
            ("image", ("b.jpg", b"def", "image/jpeg")),
        ],
    )
    assert response.status_code == 400


def test_oversize_image_is_413(small_limits_client):
    # Limit for this client is 200 000 bytes.
    just_over = post_image(small_limits_client, b"\xff\xd8\xff" + b"\x00" * 199_998)
    assert just_over.status_code == 413
    assert set(just_over.json()) == {"detail"}

    way_over = post_image(small_limits_client, b"\x00" * 2_000_000)
    assert way_over.status_code == 413


def test_oversize_streamed_body_without_content_length_is_413(small_limits_client):
    boundary = "testboundary"
    head = (
        f"--{boundary}\r\n"
        'Content-Disposition: form-data; name="image"; filename="a.jpg"\r\n'
        "Content-Type: image/jpeg\r\n\r\n"
    ).encode()

    def body():
        yield head
        for _ in range(40):  # 40 x 16 KiB = 640 KiB, well over the limit
            yield b"\x00" * 16_384
        yield f"\r\n--{boundary}--\r\n".encode()

    response = small_limits_client.post(
        "/v1/embeddings",
        headers={**AUTH, "Content-Type": f"multipart/form-data; boundary={boundary}"},
        content=body(),
    )
    assert response.status_code == 413


def test_image_at_the_byte_limit_is_not_rejected_as_too_large(small_limits_client):
    exactly_at_limit = b"\xff\xd8\xff" + b"\x00" * 199_997
    response = post_image(small_limits_client, exactly_at_limit)
    assert_failure(response, "invalid_image")  # understood, just not an image


# --------------------------------------------------------------------------- #
# invalid_image
# --------------------------------------------------------------------------- #
def assert_invalid_image(response) -> None:
    body = assert_failure(response, "invalid_image")
    assert body["face_detected"] is False
    assert body["face_count"] == 0
    assert body["quality_score"] is None


def test_random_bytes_are_invalid(client):
    data = np.random.default_rng(1).integers(0, 256, 5000, dtype=np.uint8).tobytes()
    assert_invalid_image(post_image(client, data))


def test_empty_file_is_invalid(client):
    assert_invalid_image(post_image(client, b""))


def test_text_file_renamed_to_jpg_is_invalid(client):
    text = ("This is a plain text file, not a photo.\n" * 50).encode()
    assert_invalid_image(post_image(client, text, filename="selfie.jpg", content_type="image/jpeg"))


def test_unsupported_image_types_are_invalid(client):
    image = np.full((300, 300, 3), 200, dtype=np.uint8)
    assert_invalid_image(post_image(client, encode(image, ".bmp"), "a.jpg"))
    assert_invalid_image(post_image(client, encode(image, ".tiff"), "a.jpg"))
    gif = b"GIF89a" + b"\x00" * 200
    assert_invalid_image(post_image(client, gif, "a.jpg"))


def test_truncated_jpeg_is_invalid(client, hopper):
    data = encode(hopper, ".jpg")
    for fraction in (0.1, 0.5, 0.9):
        assert_invalid_image(post_image(client, data[: int(len(data) * fraction)]))
    assert_invalid_image(post_image(client, data[:-2]))  # only the EOI marker missing


def test_corrupted_jpeg_is_invalid(client, hopper):
    data = bytearray(encode(hopper, ".jpg"))
    data[3:600] = b"\x00" * 597  # wipe the header segments, keep the JPEG magic
    assert_invalid_image(post_image(client, bytes(data)))


def test_truncated_png_and_webp_are_invalid(client, hopper):
    png = encode(hopper, ".png")
    assert_invalid_image(post_image(client, png[: len(png) // 2], "a.png", "image/png"))
    webp = encode(hopper, ".webp")
    assert_invalid_image(post_image(client, webp[: len(webp) // 2], "a.webp", "image/webp"))


def test_too_small_image_is_invalid(client, hopper_face):
    tiny = cv2.resize(hopper_face, (120, 120), interpolation=cv2.INTER_AREA)
    assert_invalid_image(post_image(client, encode(tiny)))
    # One side below the 160 px minimum is enough.
    strip = np.full((159, 800, 3), 128, dtype=np.uint8)
    assert_invalid_image(post_image(client, encode(strip, ".png"), "a.png", "image/png"))


def test_too_many_pixels_is_invalid(small_limits_client):
    # Limit for this client is 500 000 pixels; this is 1 000 000.
    big = np.full((1000, 1000, 3), 128, dtype=np.uint8)
    response = post_image(small_limits_client, encode(big, ".png"), "a.png", "image/png")
    assert_invalid_image(response)


# --------------------------------------------------------------------------- #
# no_face
# --------------------------------------------------------------------------- #
def _gradient() -> np.ndarray:
    ramp = np.linspace(0, 255, 640, dtype=np.uint8)
    return cv2.merge([np.tile(ramp, (480, 1))] * 3)


def _noise() -> np.ndarray:
    return np.random.default_rng(7).integers(0, 256, (480, 640, 3), dtype=np.uint8)


def _solid() -> np.ndarray:
    return np.full((480, 640, 3), (40, 90, 160), dtype=np.uint8)


@pytest.mark.parametrize("make_image", [_gradient, _noise, _solid], ids=["gradient", "noise", "solid"])
def test_image_without_a_face(client, make_image):
    response = post_image(client, encode(make_image(), ".png"), "a.png", "image/png")
    body = assert_failure(response, "no_face")
    assert body["face_detected"] is False
    assert body["face_count"] == 0
    assert body["quality_score"] is None


# --------------------------------------------------------------------------- #
# multiple_faces / dominant face
# --------------------------------------------------------------------------- #
def test_two_similar_sized_faces_are_rejected(client, two_faces):
    body = assert_failure(post_image(client, encode(two_faces)), "multiple_faces")
    assert body["face_detected"] is True
    assert body["face_count"] == 2
    assert 0.0 <= body["quality_score"] <= 1.0


def test_clearly_dominant_face_is_used(client, dominant_face, hopper_face):
    body = assert_success(post_image(client, encode(dominant_face)))
    assert body["face_count"] == 2
    alone = assert_success(post_image(client, encode(hopper_face)))
    assert alone["face_count"] == 1
    # The embedding is that of the large face, not the small one beside it.
    assert cosine(body["embedding"], alone["embedding"]) > 0.9


# --------------------------------------------------------------------------- #
# Success path
# --------------------------------------------------------------------------- #
def test_single_face_success(client, hopper):
    body = assert_success(post_image(client, encode(hopper)))
    assert body["face_count"] == 1
    assert body["quality_score"] >= 0.5  # sharp, frontal, large face
    assert body["model_version"] == DEFAULT_MODEL_VERSION


def test_second_portrait_also_succeeds(client, astronaut):
    body = assert_success(post_image(client, encode(astronaut, ".png"), "a.png", "image/png"))
    assert body["face_count"] == 1


def test_same_image_twice_gives_identical_embedding(client, hopper):
    data = encode(hopper)
    first = assert_success(post_image(client, data))
    second = assert_success(post_image(client, data))
    assert first["embedding"] == second["embedding"]
    assert first["quality_score"] == second["quality_score"]


def test_same_face_is_much_closer_than_different_faces(client, hopper, astronaut):
    original = assert_success(post_image(client, encode(hopper)))

    # Mild transform: 90% resize and a small brightness / contrast change.
    resized = cv2.resize(hopper, None, fx=0.9, fy=0.9, interpolation=cv2.INTER_AREA)
    adjusted = cv2.convertScaleAbs(resized, alpha=1.05, beta=12)
    transformed = assert_success(post_image(client, encode(adjusted, quality=85)))

    other = assert_success(post_image(client, encode(astronaut)))

    same = cosine(original["embedding"], transformed["embedding"])
    different = cosine(original["embedding"], other["embedding"])
    assert same > 0.8
    assert different < 0.4
    assert same - different > 0.4


def test_png_and_webp_are_accepted(client, hopper):
    jpeg = assert_success(post_image(client, encode(hopper)))
    png = assert_success(post_image(client, encode(hopper, ".png"), "a.png", "image/png"))
    webp = assert_success(post_image(client, encode(hopper, ".webp"), "a.webp", "image/webp"))
    assert cosine(jpeg["embedding"], png["embedding"]) > 0.95
    assert cosine(jpeg["embedding"], webp["embedding"]) > 0.95


def test_content_is_what_counts_not_the_filename(client, hopper):
    # A real PNG uploaded with a misleading name and content type still works.
    response = post_image(client, encode(hopper, ".png"), "notes.txt", "text/plain")
    assert_success(response)


def test_large_image_is_downscaled_not_rejected(client, hopper):
    # 2048x2400: above the 1600 px working size.
    big = cv2.resize(hopper, None, fx=4.0, fy=4.0, interpolation=cv2.INTER_CUBIC)
    assert max(big.shape[:2]) > 1600
    body = assert_success(post_image(client, encode(big, quality=90)))
    reference = assert_success(post_image(client, encode(hopper)))
    assert cosine(body["embedding"], reference["embedding"]) > 0.85


def test_close_up_face_filling_the_frame_is_detected(client, hopper):
    # The face box itself, edge to edge, blown up to 1600 px: far larger than
    # the detector's native range, so this needs the multi-scale detection
    # (single-pass detection at 1600 px or at 640 px finds nothing here).
    close_up = cv2.resize(hopper[121:333, 183:354], (1291, 1600), interpolation=cv2.INTER_CUBIC)
    body = assert_success(post_image(client, encode(close_up, quality=90)))
    assert body["face_count"] == 1
    reference = assert_success(post_image(client, encode(hopper)))
    assert cosine(body["embedding"], reference["embedding"]) > 0.8


# --------------------------------------------------------------------------- #
# low_quality
# --------------------------------------------------------------------------- #
def test_heavily_blurred_face_is_low_quality(client, hopper):
    sharp = assert_success(post_image(client, encode(hopper)))
    blurred = cv2.GaussianBlur(hopper, (0, 0), 8)
    body = assert_failure(post_image(client, encode(blurred)), "low_quality")
    assert body["face_detected"] is True
    assert body["face_count"] == 1
    assert 0.0 <= body["quality_score"] < 0.3
    assert body["quality_score"] < sharp["quality_score"]


def test_quality_drops_with_blur_and_with_small_faces(client, hopper):
    def quality(image: np.ndarray) -> float:
        return post_image(client, encode(image)).json()["quality_score"]

    sharp = quality(hopper)
    assert quality(cv2.GaussianBlur(hopper, (0, 0), 3)) < sharp
    assert quality(cv2.resize(hopper, None, fx=0.4, fy=0.4, interpolation=cv2.INTER_AREA)) < sharp


# --------------------------------------------------------------------------- #
# Privacy properties
# --------------------------------------------------------------------------- #
def test_upload_larger_than_1mb_never_rolls_over_to_disk(client, monkeypatch):
    rollovers: list[int] = []
    original = tempfile.SpooledTemporaryFile.rollover

    def recording_rollover(self):
        rollovers.append(1)
        return original(self)

    monkeypatch.setattr(tempfile.SpooledTemporaryFile, "rollover", recording_rollover)

    noise = np.random.default_rng(3).integers(0, 256, (900, 900, 3), dtype=np.uint8)
    data = encode(noise, ".png")
    assert len(data) > 2 * 1024 * 1024  # well past Starlette's default 1 MiB spool size
    response = post_image(client, data, "a.png", "image/png")
    assert response.status_code == 200
    assert response.json()["error_code"] == "no_face"
    assert rollovers == []


def test_logs_contain_only_request_id_outcome_timings_and_face_count(client, hopper, caplog):
    service_logger = logging.getLogger("ai_service")
    service_logger.addHandler(caplog.handler)
    try:
        with caplog.at_level(logging.INFO, logger="ai_service"):
            response = post_image(
                client, encode(hopper), headers={**AUTH, "X-Request-ID": "req-abc.123"}
            )
            post_image(client, b"garbage", headers=AUTH)
    finally:
        service_logger.removeHandler(caplog.handler)

    body = assert_success(response)
    assert response.headers["X-Request-ID"] == "req-abc.123"
    assert response.headers["Cache-Control"] == "no-store"

    lines = [record.getMessage() for record in caplog.records if record.name == "ai_service"]
    assert len(lines) == 2
    assert "request_id=req-abc.123" in lines[0]
    assert "outcome=ok" in lines[0] and "face_count=1" in lines[0]
    assert "detect_ms=" in lines[0] and "embed_ms=" in lines[0] and "total_ms=" in lines[0]
    assert "outcome=invalid_image" in lines[1]
    first_value = repr(body["embedding"][0])
    for line in lines:
        assert TOKEN not in line
        assert first_value not in line
        assert "garbage" not in line
        assert len(line) < 300


def test_unexpected_engine_failure_is_a_generic_500(client, hopper, monkeypatch):
    def boom(image):
        raise RuntimeError("internal detail that must not reach the caller")

    monkeypatch.setattr(client.app.state.engine, "analyze", boom)
    response = post_image(client, encode(hopper))
    assert response.status_code == 500
    assert response.json() == {"detail": "Internal error."}


def test_authentication_is_checked_before_the_body_is_considered(small_limits_client):
    # An oversize body would be a 413 for an authenticated caller; without a
    # valid token the answer is 401 and the body is never parsed.
    response = post_image(small_limits_client, b"\x00" * 1_000_000, headers={})
    assert response.status_code == 401


def test_unsafe_request_id_is_replaced(client):
    response = client.get("/health", headers={"X-Request-ID": "bad id\twith spaces"})
    request_id = response.headers["X-Request-ID"]
    assert request_id != "bad id\twith spaces"
    assert len(request_id) == 32
