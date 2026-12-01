# syntax=docker/dockerfile:1
FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1 \
    AI_MODEL_DIR=/app/models

WORKDIR /app

COPY requirements.txt ./
RUN pip install -r requirements.txt

# Fetch the weights at build time. The script checks each file against the
# size and SHA-256 pinned inside it and fails the build on any mismatch.
COPY scripts/download_models.py scripts/download_models.py
RUN python scripts/download_models.py --dest /app/models

COPY app ./app

# Run unprivileged; the code and weights stay root-owned and read-only.
RUN groupadd --system --gid 10001 app \
    && useradd --system --uid 10001 --gid app --no-create-home --shell /usr/sbin/nologin app
USER 10001:10001

EXPOSE 8001

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD ["python", "-c", "import sys, urllib.request; sys.exit(0 if urllib.request.urlopen('http://127.0.0.1:8001/health', timeout=3).status == 200 else 1)"]

# AI_SERVICE_TOKEN must be provided at run time; it is deliberately not baked
# into the image, and the service exits immediately without it.
CMD ["uvicorn", "app.main:create_app", "--factory", "--host", "0.0.0.0", "--port", "8001"]
