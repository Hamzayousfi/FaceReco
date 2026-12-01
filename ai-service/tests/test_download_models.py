"""The model download script: pinned hashes and verification."""

from __future__ import annotations

import importlib.util
import sys

import pytest

from tests.helpers import MODEL_DIR, SERVICE_ROOT


@pytest.fixture(scope="module")
def script():
    path = SERVICE_ROOT / "scripts" / "download_models.py"
    spec = importlib.util.spec_from_file_location("download_models", path)
    module = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = module  # dataclasses resolves annotations via sys.modules
    try:
        spec.loader.exec_module(module)
        yield module
    finally:
        sys.modules.pop(spec.name, None)


def test_pins_are_complete_and_use_https(script):
    assert [model.filename for model in script.MODELS] == [
        "face_detection_yunet_2023mar.onnx",
        "face_recognition_sface_2021dec.onnx",
    ]
    for model in script.MODELS:
        assert model.url.startswith("https://github.com/opencv/opencv_zoo/")
        assert len(model.sha256) == 64 and int(model.sha256, 16) >= 0
        assert model.size > 100_000  # real weights, not a Git LFS pointer


def test_installed_models_match_the_pinned_hashes(script, models_present):
    for model in script.MODELS:
        script.verify(MODEL_DIR / model.filename, model)


def test_lfs_pointer_or_error_page_is_rejected(script, tmp_path):
    pointer = tmp_path / "pointer.onnx"
    pointer.write_text(
        "version https://git-lfs.github.com/spec/v1\noid sha256:abc\nsize 38696353\n"
    )
    with pytest.raises(script.VerificationError, match="size"):
        script.verify(pointer, script.MODELS[1])


def test_right_size_wrong_content_is_rejected(script, tmp_path):
    model = script.MODELS[0]
    fake = tmp_path / model.filename
    fake.write_bytes(b"\x00" * model.size)
    with pytest.raises(script.VerificationError, match="sha256"):
        script.verify(fake, model)


def test_existing_valid_models_are_not_downloaded_again(script, models_present, monkeypatch):
    def no_network(*args, **kwargs):
        raise AssertionError("must not download when verified files are present")

    monkeypatch.setattr(script, "download", no_network)
    paths = script.ensure_models(MODEL_DIR)
    assert [path.name for path in paths] == [model.filename for model in script.MODELS]
