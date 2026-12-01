# FaceMatch AI service

Private HTTP microservice that turns one photo into one face embedding. It is
called by the FaceMatch Laravel application's queue workers and does AI work
only:

- receives an image, detects the face, returns a 128-dimension embedding and a quality score;
- has no user accounts, no database, no storage, and makes no outbound calls at request time;
- never writes an upload to disk and never logs image bytes, embeddings or tokens;
- performs **no** inference of age, gender, ethnicity, emotion or any other sensitive attribute.

Stack: Python 3.12, FastAPI, OpenCV (`cv2.FaceDetectorYN` + `cv2.FaceRecognizerSF`), CPU only.

## Before production: operator responsibilities

> **You must verify the following yourself. Nothing in this repository is legal advice or a fitness guarantee.**
>
> 1. **Licences and training-data terms.** Confirm that the licences of both
>    model files, _and the terms of the datasets they were trained on_, permit
>    your intended (commercial, biometric) use in your jurisdictions. The
>    licences listed below are what the upstream repository states; check them
>    at the source.
> 2. **Accuracy, bias and false-match evaluation.** Run your own evaluation on
>    data representative of your users: accuracy, error rates across demographic
>    groups, and the false-match rate at the thresholds you choose. No such
>    evaluation ships with this service.
> 3. **Biometric-data law.** Face embeddings are biometric data in many
>    jurisdictions (e.g. GDPR art. 9, BIPA). Consent, retention and deletion are
>    handled by the Laravel application, not here.

## Models

| Role      | Model              | File                                  | Upstream licence |
| --------- | ------------------ | ------------------------------------- | ---------------- |
| Detection | YuNet (OpenCV Zoo) | `face_detection_yunet_2023mar.onnx`   | MIT              |
| Embedding | SFace (OpenCV Zoo) | `face_recognition_sface_2021dec.onnx` | Apache-2.0       |

Source: <https://github.com/opencv/opencv_zoo> (`models/face_detection_yunet`, `models/face_recognition_sface`).

The weights are **not committed**. `scripts/download_models.py` downloads them
into `models/` and verifies size and SHA-256 against values pinned in the script:

| File                                  | Size (bytes) | SHA-256                                                            |
| ------------------------------------- | ------------ | ------------------------------------------------------------------ |
| `face_detection_yunet_2023mar.onnx`   | 232589       | `8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4` |
| `face_recognition_sface_2021dec.onnx` | 38696353     | `0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79` |

### Embeddings and thresholds

- Output is SFace's 128-d feature, **L2-normalised**; compare with **cosine** similarity
  (for unit vectors this equals the dot product).
- SFace's commonly cited **same-identity** cosine-similarity threshold is **0.363**
  (similarity at or above it is treated as "same person" in the OpenCV demo).
- FaceMatch looks for **look-alikes**, not identity verification, so that number is
  only a reference point. Match thresholds are configured on the **Laravel side**;
  this service never compares embeddings.
- Embeddings from different `model_version` values are not comparable. Change
  `AI_MODEL_VERSION` whenever the models or preprocessing change and re-embed.

## Setup (local)

Windows PowerShell:

```powershell
cd ai-service
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements-dev.txt
.\.venv\Scripts\python.exe scripts\download_models.py
$env:AI_SERVICE_TOKEN = "local-dev-token"
.\.venv\Scripts\python.exe -m uvicorn app.main:create_app --factory --host 127.0.0.1 --port 8001
```

Linux / macOS:

```bash
cd ai-service
python3.12 -m venv .venv
.venv/bin/pip install -r requirements-dev.txt
.venv/bin/python scripts/download_models.py
AI_SERVICE_TOKEN=local-dev-token .venv/bin/uvicorn app.main:create_app --factory --host 127.0.0.1 --port 8001
```

`--factory` matters: the app is built by `create_app()`, which is where the
configuration is validated. Instead of exporting variables you can copy
`.env.example` to `.env`; real environment variables take precedence over `.env`.

Try it:

```bash
curl http://127.0.0.1:8001/health
curl -H "Authorization: Bearer local-dev-token" http://127.0.0.1:8001/v1/model
curl -H "Authorization: Bearer local-dev-token" -F "image=@photo.jpg" http://127.0.0.1:8001/v1/embeddings
```

### Docker

```bash
docker build -t facematch-ai .
docker run --rm -p 8001:8001 -e AI_SERVICE_TOKEN="$(python -c 'import secrets; print(secrets.token_urlsafe(48))')" facematch-ai
```

The image is based on `python:3.12-slim`, runs as a non-root user, downloads the
weights at build time (hash-verified, the build fails on mismatch), listens on
`0.0.0.0:8001` and has a `HEALTHCHECK` on `/health`. The token is supplied at run
time and is never baked into the image.

Keep the service on a private network. It speaks plain HTTP; if traffic leaves a
trusted host or network, put TLS in front of it.

## Configuration

| Variable                       | Default                       | Meaning                                                                                                                        |
| ------------------------------ | ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `AI_SERVICE_TOKEN`             | _(required)_                  | Shared bearer token. **The service refuses to start if unset or blank.**                                                       |
| `AI_MODEL_DIR`                 | `models`                      | Directory holding the two `.onnx` files.                                                                                       |
| `AI_MODEL_VERSION`             | `sface-2021dec+yunet-2023mar` | Label returned with every response.                                                                                            |
| `AI_MAX_IMAGE_BYTES`           | `10485760`                    | Largest accepted image file; larger requests get 413.                                                                          |
| `AI_MIN_IMAGE_SIDE`            | `160`                         | Shorter side below this (px) → `invalid_image`.                                                                                |
| `AI_MAX_IMAGE_SIDE`            | `1600`                        | Longer side above this (px) is downscaled to it, not rejected.                                                                 |
| `AI_DETECTION_SCORE_THRESHOLD` | `0.8`                         | Minimum YuNet confidence for a detection to count as a face.                                                                   |
| `AI_MIN_QUALITY_SCORE`         | `0.3`                         | Quality below this → `low_quality`.                                                                                            |
| `AI_DOMINANT_FACE_RATIO`       | `3.0`                         | With several faces, the largest must have at least this many times the area of the second largest to be used.                  |
| `AI_MAX_IMAGE_PIXELS`          | `40000000`                    | Declared width × height above this → `invalid_image`, checked from the file header before decoding (decompression-bomb guard). |
| `AI_INFERENCE_CONCURRENCY`     | `2`                           | Images decoded / analysed at once. Model calls themselves are serialised by a lock.                                            |

Invalid values stop the service at startup with a message naming the variable
(values are never echoed).

## API

All responses are JSON. Every response carries an `X-Request-ID` header (a
caller-supplied `X-Request-ID` made of up to 64 letters, digits, `.`, `_`, `-`
is reused; otherwise one is generated). The interactive docs and OpenAPI schema
are disabled.

### Authentication

Every `/v1/*` route requires `Authorization: Bearer <AI_SERVICE_TOKEN>`. The
token is compared in constant time. Missing or wrong → `401 {"detail": "..."}`.
Authentication is checked before the request body is read.

### `GET /health` (no auth)

```json
{ "status": "ok", "model_loaded": true }
```

Nothing else is disclosed. The models load once at startup; if they cannot be
loaded the process exits instead of serving.

### `GET /v1/model`

```json
{
    "model_version": "sface-2021dec+yunet-2023mar",
    "embedding_dimensions": 128,
    "distance_metric": "cosine",
    "detector": "yunet-2023mar",
    "recognizer": "sface-2021dec"
}
```

### `POST /v1/embeddings`

`multipart/form-data` with exactly one file field named `image`.

A request that was understood always returns **HTTP 200** with all of these keys:

```json
{
    "success": true,
    "face_detected": true,
    "face_count": 1,
    "embedding": [0.0123, -0.0456, "... 128 floats ..."],
    "model_version": "sface-2021dec+yunet-2023mar",
    "embedding_dimensions": 128,
    "quality_score": 0.93,
    "error_code": null,
    "message": null
}
```

Failures are also HTTP 200, with `success: false`, `embedding: null`, a
user-safe English `message`, and one of these `error_code` values:

| `error_code`     | When                                                                                                                           | `face_count` | `quality_score`           |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------ | ------------ | ------------------------- |
| `invalid_image`  | Not JPEG/PNG/WebP by content, truncated or undecodable, shorter side < `AI_MIN_IMAGE_SIDE`, or more than `AI_MAX_IMAGE_PIXELS` | `0`          | `null`                    |
| `no_face`        | No face at or above the detection threshold                                                                                    | `0`          | `null`                    |
| `multiple_faces` | More than one face and no clearly dominant one                                                                                 | actual count | score of the largest face |
| `low_quality`    | Quality of the selected face is below `AI_MIN_QUALITY_SCORE`                                                                   | actual count | actual score              |

Notes:

- `face_count` is the real number of detections. On success it can be greater
  than 1 when one face clearly dominates (e.g. a selfie with small faces in the
  background); the embedding is then that of the largest face.
- `face_detected` is `face_count > 0`.

Other status codes:

| Status | When                                                                                                                                                                                                      |
| ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `401`  | Missing or wrong bearer token.                                                                                                                                                                            |
| `413`  | Body larger than `AI_MAX_IMAGE_BYTES` (plus 64 KiB allowance for multipart framing), or the image part itself larger than `AI_MAX_IMAGE_BYTES`. Enforced from `Content-Length` and again while streaming. |
| `422`  | No file field named `image` (FastAPI validation-error shape).                                                                                                                                             |
| `400`  | Malformed multipart body, or more than one file.                                                                                                                                                          |
| `500`  | Unexpected internal error: `{"detail": "Internal error."}`.                                                                                                                                               |

## How an image is processed

1. **Read** the upload into memory with a hard byte cap (never spooled to disk).
2. **Validate by content**, ignoring filename and declared content type: magic
   bytes must be JPEG, PNG or WebP; the file must be structurally complete (JPEG
   end-of-image marker after the scan data, PNG `IEND` chunk, WebP RIFF length);
   the dimensions declared in the header must be within the pixel bounds.
3. **Decode** with OpenCV to 8-bit BGR. If the longer side exceeds
   `AI_MAX_IMAGE_SIDE` it is downscaled (area interpolation).
4. **Detect** with YuNet. YuNet misses faces larger than roughly 300–450 px, so
   detection runs on a copy whose longer side is at most 640 px and is retried at
   320 px if nothing was found; boxes and landmarks are mapped back to the
   full-size image.
5. **Select** the face: one face → use it; several → use the largest only if its
   box area is at least `AI_DOMINANT_FACE_RATIO` × the second largest, otherwise
   `multiple_faces`.
6. **Align** with `FaceRecognizerSF.alignCrop` (5 landmarks → 112×112 crop) from
   the full-size image and compute the **quality score**.
7. **Embed** with `FaceRecognizerSF.feature`, L2-normalise, return.

EXIF orientation: the Laravel app re-encodes and strips EXIF before calling.
(OpenCV's decoder does apply an EXIF orientation tag if one is present.)

### Quality score

`quality_score` is a **heuristic in [0, 1], not a calibrated metric**. It is not a
probability and has not been validated against recognition accuracy; treat the
default threshold as a starting point and tune it on your own data. It is
deterministic and is the product of four factors, each in [0, 1]:

```
quality = confidence × size × sharpness × pose
```

| Factor       | Definition                                                                                            |
| ------------ | ----------------------------------------------------------------------------------------------------- |
| `confidence` | YuNet's detection score for the face.                                                                 |
| `size`       | `min(1, shorter side of the face box / 112 px)`: full marks from 112 px, the recogniser's input size. |
| `sharpness`  | `min(1, variance of the Laplacian of the grayscale aligned 112×112 crop / 200)`.                      |
| `pose`       | Eye/nose symmetry: the nose tip is projected onto the line through the eyes; `1 −                     | 2t − 1 | `where`t` is its position between them (0.5 = centred = frontal). Clamped to [0, 1]; insensitive to in-plane rotation. |

A product is used so that one bad factor (tiny, blurred, or strongly turned
face) is enough to lower the score. Known limits: the sharpness measure also
rewards noise and texture, large blurry faces look sharper once reduced to
112 px, and the pose term only sees left/right turn (yaw), not up/down tilt.

Indicative values measured with the test portraits: a sharp frontal 170 px
face ≈ 0.93; a 90 px face ≈ 0.65; Gaussian blur σ=3 ≈ 0.47; σ=5 ≈ 0.12.

## Logging

One line per embedding request, containing only the request id, outcome code,
face count and timings:

```
embedding request_id=69f5e616dbd24637b6e51dc75e9a093d outcome=ok face_count=1 decode_ms=2.5 detect_ms=22.7 embed_ms=26.3 total_ms=53.0
```

Image bytes, filenames, embeddings and tokens are never logged. Uvicorn's access
log (method, path, status) is separate and can be disabled with `--no-access-log`.

OpenCV 5 prints `setPreferableTarget Targets are not supported by the new graph
engine for now` once per model at startup; it is harmless.

## Tests

```powershell
.\.venv\Scripts\python.exe -m pytest
```

The suite runs against the **real** models (download them first) through the
HTTP API: auth, health, invalid / mislabelled / truncated / corrupted / too-small
/ oversize inputs, no-face, multiple faces, dominant face, success, determinism,
same-face vs different-face similarity, low quality, in-memory upload handling
and log contents.

Face photos are not committed. On first run `tests/conftest.py` downloads two
portraits into `tests/.fixture-cache/` (gitignored) and verifies their SHA-256:
`grace_hopper.jpg` (U.S. Navy portrait, from matplotlib's sample data, tag
`v3.9.2`) and `astronaut.png` (NASA portrait, from scikit-image's data, tag
`v0.24.0`). Both are distributed upstream as public-domain US-government works;
verify that yourself before redistributing them. If they are neither cached nor
downloadable, the tests that need them are **skipped** (the summary line shows
how many), so check for skips in CI.

## Layout

```
app/main.py       app factory, routes, request-id middleware, logging
app/config.py     settings from AI_* environment variables (fail closed)
app/auth.py       constant-time bearer-token check
app/upload.py     bounded, memory-only multipart reading
app/imaging.py    content sniffing, header checks, decoding, downscaling
app/engine.py     YuNet detection, SFace embedding, quality heuristic
app/schemas.py    response models (the wire contract)
scripts/download_models.py   hash-verified model download
tests/            pytest suite
```

## Operational notes

- One worker process holds one copy of the models (about 40 MB on disk). Model
  calls are serialised by a lock, so scale throughput with more processes
  (`--workers N`) or containers rather than threads.
- Dependencies are pinned in `requirements.txt`. `app/upload.py` sets
  `spool_max_size` on Starlette's `MultiPartParser` to keep uploads in memory;
  a test fails if an upgrade changes that behaviour.
