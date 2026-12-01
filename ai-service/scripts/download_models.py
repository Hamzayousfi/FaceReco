#!/usr/bin/env python3
"""Download the face detection / recognition model weights and verify them.

Usage:
    python scripts/download_models.py [--dest models] [--force]

The weights are NOT committed to the repository. Each file is downloaded over
HTTPS (certificate verification is always on), checked against a pinned size
and SHA-256, and only then moved into place. A file that fails verification is
never left behind under its final name.

Standard library only, so it can run before the service dependencies exist
(e.g. as an early Docker build step).
"""

from __future__ import annotations

import argparse
import hashlib
import os
import sys
import tempfile
import urllib.request
from dataclasses import dataclass
from pathlib import Path

CHUNK = 1024 * 256
TIMEOUT_SECONDS = 120


@dataclass(frozen=True)
class ModelFile:
    filename: str
    url: str
    sha256: str
    size: int
    license: str


MODELS: tuple[ModelFile, ...] = (
    ModelFile(
        filename="face_detection_yunet_2023mar.onnx",
        url=(
            "https://github.com/opencv/opencv_zoo/raw/main/models/"
            "face_detection_yunet/face_detection_yunet_2023mar.onnx"
        ),
        sha256="8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4",
        size=232_589,
        license="MIT",
    ),
    ModelFile(
        filename="face_recognition_sface_2021dec.onnx",
        url=(
            "https://github.com/opencv/opencv_zoo/raw/main/models/"
            "face_recognition_sface/face_recognition_sface_2021dec.onnx"
        ),
        sha256="0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79",
        size=38_696_353,
        license="Apache-2.0",
    ),
)


class VerificationError(RuntimeError):
    """Raised when a downloaded or existing file does not match its pin."""


def sha256_of(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for block in iter(lambda: handle.read(CHUNK), b""):
            digest.update(block)
    return digest.hexdigest()


def verify(path: Path, model: ModelFile) -> None:
    """Raise VerificationError unless ``path`` matches the pinned size and hash."""
    actual_size = path.stat().st_size
    if actual_size != model.size:
        raise VerificationError(
            f"{model.filename}: size {actual_size} bytes, expected {model.size} "
            "(a few hundred bytes usually means a Git LFS pointer or an error page)"
        )
    actual_hash = sha256_of(path)
    if actual_hash != model.sha256:
        raise VerificationError(
            f"{model.filename}: sha256 {actual_hash}, expected {model.sha256}"
        )


def download(model: ModelFile, dest_dir: Path) -> Path:
    """Download one model into ``dest_dir`` atomically, verifying before rename."""
    target = dest_dir / model.filename
    request = urllib.request.Request(
        model.url, headers={"User-Agent": "model-downloader"}
    )
    fd, tmp_name = tempfile.mkstemp(
        prefix=model.filename + ".", suffix=".part", dir=dest_dir
    )
    tmp_path = Path(tmp_name)
    try:
        with os.fdopen(fd, "wb") as out:
            with urllib.request.urlopen(request, timeout=TIMEOUT_SECONDS) as response:
                for block in iter(lambda: response.read(CHUNK), b""):
                    out.write(block)
        verify(tmp_path, model)
        os.replace(tmp_path, target)
    finally:
        if tmp_path.exists():
            tmp_path.unlink()
    return target


def ensure_models(dest_dir: Path, force: bool = False) -> list[Path]:
    """Make sure every pinned model exists in ``dest_dir`` and verifies."""
    dest_dir.mkdir(parents=True, exist_ok=True)
    paths: list[Path] = []
    for model in MODELS:
        target = dest_dir / model.filename
        if target.exists() and not force:
            try:
                verify(target, model)
            except VerificationError as exc:
                print(f"[stale] {exc}; re-downloading", file=sys.stderr)
            else:
                print(f"[ok]    {model.filename} already present and verified")
                paths.append(target)
                continue
        print(f"[fetch] {model.filename} <- {model.url}")
        paths.append(download(model, dest_dir))
        print(f"[ok]    {model.filename} sha256={model.sha256} ({model.size} bytes)")
    return paths


def main(argv: list[str] | None = None) -> int:
    default_dest = Path(__file__).resolve().parent.parent / "models"
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument(
        "--dest",
        type=Path,
        default=default_dest,
        help=f"target directory (default: {default_dest})",
    )
    parser.add_argument(
        "--force", action="store_true", help="re-download even if a valid file exists"
    )
    args = parser.parse_args(argv)
    try:
        ensure_models(args.dest, force=args.force)
    except VerificationError as exc:
        print(f"[fail]  {exc}", file=sys.stderr)
        return 2
    except OSError as exc:
        print(f"[fail]  download error: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
