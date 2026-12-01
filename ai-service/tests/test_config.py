"""Configuration and startup behaviour (fail closed)."""

from __future__ import annotations

import pytest
from fastapi.testclient import TestClient

from app.config import ConfigurationError, load_settings
from app.engine import ModelLoadError
from app.main import create_app
from tests.helpers import AUTH, MODEL_DIR, make_settings, post_image

ENV_VARS = (
    "AI_SERVICE_TOKEN",
    "AI_MODEL_DIR",
    "AI_MODEL_VERSION",
    "AI_MAX_IMAGE_BYTES",
    "AI_MIN_IMAGE_SIDE",
    "AI_MAX_IMAGE_SIDE",
    "AI_MAX_IMAGE_PIXELS",
    "AI_DETECTION_SCORE_THRESHOLD",
    "AI_MIN_QUALITY_SCORE",
    "AI_DOMINANT_FACE_RATIO",
    "AI_INFERENCE_CONCURRENCY",
)


@pytest.fixture
def clean_env(monkeypatch, tmp_path):
    """No AI_* variables and a working directory without a .env file."""
    for name in ENV_VARS:
        monkeypatch.delenv(name, raising=False)
    monkeypatch.chdir(tmp_path)
    return monkeypatch


def test_refuses_to_start_without_a_token(clean_env):
    with pytest.raises(ConfigurationError, match="AI_SERVICE_TOKEN"):
        load_settings()
    with pytest.raises(ConfigurationError, match="AI_SERVICE_TOKEN"):
        create_app()


@pytest.mark.parametrize("value", ["", "   ", "\t"])
def test_refuses_to_start_with_a_blank_token(clean_env, value):
    clean_env.setenv("AI_SERVICE_TOKEN", value)
    with pytest.raises(ConfigurationError, match="AI_SERVICE_TOKEN"):
        create_app()


def test_defaults(clean_env):
    clean_env.setenv("AI_SERVICE_TOKEN", "secret-value")
    settings = load_settings()
    assert settings.service_token.get_secret_value() == "secret-value"
    assert str(settings.model_dir) == "models"
    assert settings.model_version == "sface-2021dec+yunet-2023mar"
    assert settings.max_image_bytes == 10 * 1024 * 1024
    assert settings.min_image_side == 160
    assert settings.max_image_side == 1600
    assert settings.detection_score_threshold == 0.8
    assert settings.min_quality_score == 0.3
    assert settings.dominant_face_ratio == 3.0


def test_values_come_from_the_environment(clean_env):
    clean_env.setenv("AI_SERVICE_TOKEN", "secret-value")
    clean_env.setenv("AI_MODEL_DIR", "/opt/models")
    clean_env.setenv("AI_MODEL_VERSION", "custom-v2")
    clean_env.setenv("AI_MAX_IMAGE_BYTES", "12345")
    clean_env.setenv("AI_MIN_IMAGE_SIDE", "200")
    clean_env.setenv("AI_MAX_IMAGE_SIDE", "1200")
    clean_env.setenv("AI_DETECTION_SCORE_THRESHOLD", "0.9")
    clean_env.setenv("AI_MIN_QUALITY_SCORE", "0.5")
    clean_env.setenv("AI_DOMINANT_FACE_RATIO", "4.5")
    settings = load_settings()
    assert settings.model_dir.as_posix() == "/opt/models"
    assert settings.model_version == "custom-v2"
    assert settings.max_image_bytes == 12345
    assert settings.min_image_side == 200
    assert settings.max_image_side == 1200
    assert settings.detection_score_threshold == 0.9
    assert settings.min_quality_score == 0.5
    assert settings.dominant_face_ratio == 4.5


def test_invalid_values_are_rejected_without_echoing_the_token(clean_env):
    clean_env.setenv("AI_SERVICE_TOKEN", "super-secret-token")
    clean_env.setenv("AI_MIN_QUALITY_SCORE", "7")
    with pytest.raises(ConfigurationError) as excinfo:
        load_settings()
    assert "AI_MIN_QUALITY_SCORE" in str(excinfo.value)
    assert "super-secret-token" not in str(excinfo.value)


def test_max_side_must_not_be_below_min_side(clean_env):
    clean_env.setenv("AI_SERVICE_TOKEN", "secret-value")
    clean_env.setenv("AI_MIN_IMAGE_SIDE", "500")
    clean_env.setenv("AI_MAX_IMAGE_SIDE", "400")
    with pytest.raises(ConfigurationError, match="AI_MAX_IMAGE_SIDE"):
        load_settings()


def test_token_is_not_exposed_by_repr():
    settings = make_settings(service_token="super-secret-token")
    assert "super-secret-token" not in repr(settings)
    assert "super-secret-token" not in str(settings)


def test_startup_fails_when_model_files_are_missing(tmp_path):
    app = create_app(make_settings(model_dir=tmp_path))
    with pytest.raises(ModelLoadError, match="download_models"):
        with TestClient(app):
            pass


def test_model_version_is_taken_from_config(models_present):
    assert MODEL_DIR.is_dir()
    with TestClient(create_app(make_settings(model_version="custom-v2"))) as client:
        assert client.get("/v1/model", headers=AUTH).json()["model_version"] == "custom-v2"
        assert post_image(client, b"not an image").json()["model_version"] == "custom-v2"
