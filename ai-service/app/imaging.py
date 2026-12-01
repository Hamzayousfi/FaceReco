"""Image validation and decoding. Everything here works on in-memory bytes.

Validation is by content only: the upload's filename and declared content type
are never consulted.
"""

from __future__ import annotations

import cv2
import numpy as np

_PNG_SIGNATURE = b"\x89PNG\r\n\x1a\n"
_PNG_IEND = b"IEND\xaeB`\x82"
_JPEG_SOI = b"\xff\xd8\xff"
_JPEG_EOI = b"\xff\xd9"
# Start-of-frame markers carry the image dimensions. C4 (DHT), C8 (JPG) and
# CC (DAC) share the range but are not frame headers.
_JPEG_SOF_MARKERS = frozenset(range(0xC0, 0xD0)) - {0xC4, 0xC8, 0xCC}

_MSG_UNSUPPORTED = "The file is not a supported image. Please upload a JPEG, PNG or WebP photo."
_MSG_CORRUPTED = "The image appears to be corrupted or incomplete. Please upload it again."
_MSG_TOO_LARGE = "The image resolution is too high. Please upload a smaller photo."


class ImageError(Exception):
    """The upload cannot be used as an image. ``message`` is safe to show to a user."""

    def __init__(self, message: str) -> None:
        super().__init__(message)
        self.message = message


def sniff_format(data: bytes) -> str | None:
    """Identify the container from its magic bytes: 'jpeg', 'png', 'webp' or None."""
    if data.startswith(_JPEG_SOI):
        return "jpeg"
    if data.startswith(_PNG_SIGNATURE):
        return "png"
    if len(data) >= 12 and data[:4] == b"RIFF" and data[8:12] == b"WEBP":
        return "webp"
    return None


def _jpeg_layout(data: bytes) -> tuple[int, int, int] | None:
    """Walk the JPEG segments; return (width, height, offset of first scan)."""
    size = len(data)
    pos = 2
    dimensions: tuple[int, int] | None = None
    while pos < size:
        if data[pos] != 0xFF:
            return None
        while pos < size and data[pos] == 0xFF:  # optional fill bytes
            pos += 1
        if pos >= size:
            return None
        marker = data[pos]
        pos += 1
        if marker == 0x01 or 0xD0 <= marker <= 0xD8:  # standalone markers
            continue
        if marker == 0xD9:  # end of image before any scan
            return None
        if pos + 2 > size:
            return None
        length = int.from_bytes(data[pos : pos + 2], "big")
        if length < 2:
            return None
        if marker == 0xDA:  # start of scan: the frame header must precede it
            if dimensions is None:
                return None
            return dimensions[0], dimensions[1], pos
        if marker in _JPEG_SOF_MARKERS:
            if pos + 7 > size:
                return None
            height = int.from_bytes(data[pos + 3 : pos + 5], "big")
            width = int.from_bytes(data[pos + 5 : pos + 7], "big")
            dimensions = (width, height)
        pos += length
    return None


def _jpeg_dimensions(data: bytes) -> tuple[int, int] | None:
    layout = _jpeg_layout(data)
    if layout is None:
        return None
    width, height, scan_offset = layout
    # 0xFF bytes inside entropy-coded data are always followed by 0x00 or a
    # restart marker, so an FFD9 after the first scan can only be a real
    # end-of-image marker. Its absence means the file was cut short. (Searching
    # from the scan, not from the start, skips EOIs of embedded EXIF thumbnails.)
    if data.find(_JPEG_EOI, scan_offset) == -1:
        return None
    return width, height


def _png_dimensions(data: bytes) -> tuple[int, int] | None:
    if len(data) < 33 or data[12:16] != b"IHDR":
        return None
    if data.rfind(_PNG_IEND) == -1:  # no terminating chunk: truncated
        return None
    width = int.from_bytes(data[16:20], "big")
    height = int.from_bytes(data[20:24], "big")
    return width, height


def _webp_dimensions(data: bytes) -> tuple[int, int] | None:
    if len(data) < 30:
        return None
    riff_size = int.from_bytes(data[4:8], "little")
    if riff_size + 8 > len(data):  # container announces more bytes than we have
        return None
    chunk = data[12:16]
    if chunk == b"VP8 ":  # lossy
        if data[23:26] != b"\x9d\x01\x2a":
            return None
        width = int.from_bytes(data[26:28], "little") & 0x3FFF
        height = int.from_bytes(data[28:30], "little") & 0x3FFF
        return width, height
    if chunk == b"VP8L":  # lossless
        if data[20] != 0x2F:
            return None
        bits = int.from_bytes(data[21:25], "little")
        return (bits & 0x3FFF) + 1, ((bits >> 14) & 0x3FFF) + 1
    if chunk == b"VP8X":  # extended (alpha, animation, metadata)
        width = int.from_bytes(data[24:27], "little") + 1
        height = int.from_bytes(data[27:30], "little") + 1
        return width, height
    return None


_DIMENSION_READERS = {
    "jpeg": _jpeg_dimensions,
    "png": _png_dimensions,
    "webp": _webp_dimensions,
}


def _too_small(min_side: int) -> ImageError:
    return ImageError(
        f"The image is too small. Please upload a photo at least {min_side} pixels "
        "on its shortest side."
    )


def decode_image(
    data: bytes, *, min_side: int, max_side: int, max_pixels: int
) -> np.ndarray:
    """Validate and decode an upload into an 8-bit BGR array.

    Raises ``ImageError`` for anything that is not a complete JPEG/PNG/WebP
    within the configured pixel bounds. Images whose longer side exceeds
    ``max_side`` are downscaled (aspect ratio preserved) rather than rejected.
    """
    image_format = sniff_format(data)
    if image_format is None:
        raise ImageError(_MSG_UNSUPPORTED)

    # Read the declared dimensions from the header and apply the bounds before
    # decoding, so a small file cannot make us allocate a huge pixel buffer.
    declared = _DIMENSION_READERS[image_format](data)
    if declared is None:
        raise ImageError(_MSG_CORRUPTED)
    width, height = declared
    if width <= 0 or height <= 0:
        raise ImageError(_MSG_CORRUPTED)
    if width * height > max_pixels:
        raise ImageError(_MSG_TOO_LARGE)
    if min(width, height) < min_side:
        raise _too_small(min_side)

    try:
        image = cv2.imdecode(np.frombuffer(data, dtype=np.uint8), cv2.IMREAD_COLOR)
    except cv2.error:
        image = None
    if image is None or image.ndim != 3 or image.shape[2] != 3 or image.dtype != np.uint8:
        raise ImageError(_MSG_CORRUPTED)

    height, width = image.shape[:2]
    if min(width, height) < min_side:
        raise _too_small(min_side)

    longer = max(width, height)
    if longer > max_side:
        scale = max_side / longer
        new_size = (max(1, round(width * scale)), max(1, round(height * scale)))
        image = cv2.resize(image, new_size, interpolation=cv2.INTER_AREA)
    return image
