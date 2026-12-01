"""Unit tests for content sniffing, header parsing and decoding."""

from __future__ import annotations

import cv2
import numpy as np
import pytest

from app.imaging import ImageError, decode_image, sniff_format
from app.imaging import _jpeg_dimensions, _png_dimensions, _webp_dimensions
from tests.helpers import encode

LIMITS = {"min_side": 160, "max_side": 1600, "max_pixels": 40_000_000}


def _textured(height: int, width: int) -> np.ndarray:
    """A non-trivial image so that encoders produce realistic streams."""
    rng = np.random.default_rng(11)
    base = rng.integers(0, 256, (height // 8 + 1, width // 8 + 1, 3), dtype=np.uint8)
    return cv2.resize(base, (width, height), interpolation=cv2.INTER_CUBIC)


def test_sniff_format():
    image = _textured(200, 300)
    assert sniff_format(encode(image, ".jpg")) == "jpeg"
    assert sniff_format(encode(image, ".png")) == "png"
    assert sniff_format(encode(image, ".webp")) == "webp"
    assert sniff_format(encode(image, ".bmp")) is None
    assert sniff_format(b"GIF89a" + b"\x00" * 20) is None
    assert sniff_format(b"RIFF\x00\x00\x00\x00WAVEfmt ") is None
    assert sniff_format(b"hello") is None
    assert sniff_format(b"") is None


@pytest.mark.parametrize(
    ("extension", "reader", "params"),
    [
        (".jpg", _jpeg_dimensions, []),
        (".jpg", _jpeg_dimensions, [cv2.IMWRITE_JPEG_PROGRESSIVE, 1]),
        (".png", _png_dimensions, []),
        (".webp", _webp_dimensions, [cv2.IMWRITE_WEBP_QUALITY, 80]),  # lossy (VP8)
        (".webp", _webp_dimensions, [cv2.IMWRITE_WEBP_QUALITY, 101]),  # lossless (VP8L)
    ],
    ids=["jpeg-baseline", "jpeg-progressive", "png", "webp-lossy", "webp-lossless"],
)
def test_header_dimensions_match_the_decoder(extension, reader, params):
    image = _textured(203, 317)
    ok, buffer = cv2.imencode(extension, image, params)
    assert ok
    data = buffer.tobytes()
    assert reader(data) == (317, 203)
    # Cut short, the same stream is recognised as incomplete.
    assert reader(data[: len(data) // 2]) is None


def test_decode_returns_bgr_uint8():
    image = _textured(240, 320)
    decoded = decode_image(encode(image, ".png"), **LIMITS)
    assert decoded.dtype == np.uint8
    assert decoded.shape == (240, 320, 3)
    assert np.array_equal(decoded, image)  # PNG is lossless: channel order preserved


def test_grayscale_and_alpha_inputs_become_three_channels():
    gray = cv2.cvtColor(_textured(200, 200), cv2.COLOR_BGR2GRAY)
    assert decode_image(encode(gray, ".png"), **LIMITS).shape == (200, 200, 3)
    rgba = cv2.cvtColor(_textured(200, 200), cv2.COLOR_BGR2BGRA)
    assert decode_image(encode(rgba, ".png"), **LIMITS).shape == (200, 200, 3)


def test_large_image_is_downscaled_to_max_side():
    image = _textured(1000, 2400)
    decoded = decode_image(encode(image), **LIMITS)
    assert decoded.shape == (667, 1600, 3)
    portrait = _textured(2000, 500)
    assert decode_image(encode(portrait), **LIMITS).shape == (1600, 400, 3)


def test_image_within_max_side_is_not_resized():
    image = _textured(1600, 1200)
    assert decode_image(encode(image), **LIMITS).shape == (1600, 1200, 3)


@pytest.mark.parametrize("shape", [(159, 400), (400, 159), (10, 10)])
def test_too_small_is_rejected(shape):
    with pytest.raises(ImageError, match="too small"):
        decode_image(encode(_textured(*shape), ".png"), **LIMITS)


def test_pixel_limit_is_enforced_from_the_header_before_decoding(monkeypatch):
    def fail(*args, **kwargs):
        raise AssertionError("decoder must not run for an over-limit image")

    data = encode(_textured(800, 800), ".png")
    monkeypatch.setattr(cv2, "imdecode", fail)
    with pytest.raises(ImageError, match="resolution is too high"):
        decode_image(data, min_side=160, max_side=1600, max_pixels=500_000)


def test_png_claiming_huge_dimensions_is_rejected_cheaply():
    # A decompression-bomb style header: 60000 x 60000 declared in IHDR.
    data = bytearray(encode(_textured(200, 200), ".png"))
    data[16:20] = (60_000).to_bytes(4, "big")
    data[20:24] = (60_000).to_bytes(4, "big")
    with pytest.raises(ImageError, match="resolution is too high"):
        decode_image(bytes(data), **LIMITS)


@pytest.mark.parametrize(
    "data",
    [
        b"",
        b"plain text pretending to be a photo",
        b"\xff\xd8\xff",  # JPEG magic only
        b"\x89PNG\r\n\x1a\n",  # PNG magic only
        b"RIFF\x10\x00\x00\x00WEBPVP8 ",  # WebP magic only
        b"\xff\xd8\xff\xe0" + b"\x00" * 500,
    ],
)
def test_garbage_is_rejected(data):
    with pytest.raises(ImageError):
        decode_image(data, **LIMITS)


def test_jpeg_with_trailing_bytes_after_the_end_marker_is_accepted():
    data = encode(_textured(240, 320)) + b"\x00" * 64 + b"trailer"
    assert decode_image(data, **LIMITS).shape == (240, 320, 3)


def test_error_messages_are_user_safe_sentences():
    with pytest.raises(ImageError) as excinfo:
        decode_image(b"nope", **LIMITS)
    message = excinfo.value.message
    assert message.endswith(".") and "Traceback" not in message and len(message) < 200
