# FaceMatch API reference

FaceMatch has no public JSON API. The browser talks to Laravel through Inertia
(server-rendered page props over XHR), and the only machine-to-machine
interfaces are:

1. the **private AI service API** called by Laravel queue workers, and
2. the **payment webhook** endpoint called by payment providers.

There is deliberately no endpoint that accepts an arbitrary photo and returns
matches: matching only ever runs for a member's own consented photo.

---

## 1. Private AI service (`ai-service/`)

Base URL: `AI_SERVICE_URL` (private network only, default `http://127.0.0.1:8001`).

Authentication: every `/v1/*` route requires `Authorization: Bearer <AI_SERVICE_TOKEN>`
(compared in constant time). The service refuses to start without a token.
`/docs`, `/redoc` and `/openapi.json` are disabled.

### `GET /health`

No authentication. Liveness for container health checks.

```json
{ "status": "ok", "model_loaded": true }
```

### `GET /v1/model`

```json
{
    "model_version": "sface-2021dec+yunet-2023mar",
    "embedding_dimensions": 128,
    "distance_metric": "cosine",
    "detector": "face_detection_yunet_2023mar.onnx",
    "recognizer": "face_recognition_sface_2021dec.onnx"
}
```

### `POST /v1/embeddings`

`multipart/form-data` with exactly one file field, `image` (JPEG, PNG or WebP,
detected from content). The image is processed in memory and never stored.

Every understood request returns **HTTP 200** with all keys present:

```json
{
    "success": true,
    "face_detected": true,
    "face_count": 1,
    "embedding": [0.0123, -0.0456, "... 128 floats, L2-normalised ..."],
    "model_version": "sface-2021dec+yunet-2023mar",
    "embedding_dimensions": 128,
    "quality_score": 0.94,
    "error_code": null,
    "message": null
}
```

Unsuccessful analyses also return 200, with `success: false`, `embedding: null`
and one of these `error_code`s:

| `error_code`     | Meaning                                                                  |
| ---------------- | ------------------------------------------------------------------------ |
| `invalid_image`  | Not decodable, unsupported type, corrupted, too small or too many pixels |
| `no_face`        | No face above the detection threshold                                    |
| `multiple_faces` | Several faces and none clearly dominant (`AI_DOMINANT_FACE_RATIO`)       |
| `low_quality`    | Face below `AI_MIN_QUALITY_SCORE` (blur, size, pose, confidence)         |

Notes:

- On success `face_count` can be greater than 1 when one face is clearly dominant.
- `quality_score` is a documented heuristic (detector confidence × size ×
  sharpness × pose) in [0, 1], not a calibrated probability.
- HTTP errors: `400` malformed multipart or more than one file, `401` missing or
  invalid token, `413` body too large (`AI_MAX_IMAGE_BYTES`), `422` missing
  `image` field, `500` unexpected internal error.

Laravel treats 4xx/5xx, malformed bodies, wrong dimensions, non-finite or zero
vectors and an unexpected `model_version` as **retryable failures** and never
stores such an embedding (`App\Services\Ai\HttpFaceAnalysisClient`).

---

## 2. Payment webhooks

`POST /webhooks/payments/{provider}`, where `{provider}` is `stripe` or (outside
production) `sandbox`. CSRF-exempt; authenticated by the provider signature.
Rate limited to 600 requests per minute per IP.

| Response                            | Meaning                                                     |
| ----------------------------------- | ----------------------------------------------------------- |
| `200 {"status":"processed"}`        | Event applied to a payment                                  |
| `200 {"status":"duplicate"}`        | Event id already processed; nothing done                    |
| `200 {"status":"ignored"}`          | Event type not used by FaceMatch                            |
| `200 {"status":"unmatched"}`        | Valid event for an unknown payment (recorded)               |
| `400 {"error":"invalid_signature"}` | Signature missing, invalid, or outside the tolerance window |
| `404 {"error":"unknown_provider"}`  | Provider not configured                                     |

Events are stored in `payment_webhook_events` keyed by `(provider, event_id)`
before they are applied, inside the same transaction, so retries and replays are
processed at most once.

### Stripe

Header `Stripe-Signature: t=<unix>,v1=<hex hmac-sha256 of "t.payload" with STRIPE_WEBHOOK_SECRET>`;
timestamps older than `STRIPE_WEBHOOK_TOLERANCE` seconds (default 300) are rejected.

| Event                                      | Effect                                                                          |
| ------------------------------------------ | ------------------------------------------------------------------------------- |
| `checkout.session.completed`               | `succeeded` and unlock if `payment_status = paid`; otherwise stays `processing` |
| `checkout.session.async_payment_succeeded` | `succeeded` and unlock                                                          |
| `checkout.session.async_payment_failed`    | `failed`                                                                        |
| `checkout.session.expired`                 | `failed`                                                                        |
| `charge.refunded` (fully refunded)         | `refunded`, unlock revoked                                                      |

Payments are matched by `metadata.payment_id`, the checkout session id or the
payment intent id.

### Sandbox (development only)

Header `X-Sandbox-Signature: <hex hmac-sha256 of the raw body with SANDBOX_WEBHOOK_SECRET>`
(falls back to a key derived from `APP_KEY`). Body:

```json
{
    "id": "sbx_evt_…",
    "type": "payment.succeeded",
    "reference": "sbx_…",
    "payment_id": "<payment uuid>",
    "status": "succeeded",
    "charge": "sbx_ch_…",
    "failure_reason": null
}
```

---

## 3. Application routes (Inertia)

All member routes require an authenticated, **verified**, non-suspended
account (`auth`, `verified`, `active` middleware). Most also require a
completed discovery profile (`profile.complete`), and everything that touches
biometric processing or matching requires active consent (`consent`).
Mutating requests need the CSRF token (handled by Inertia). Run
`php artisan route:list --except-vendor` for the authoritative list.

| Method & path                                                                          | Name                              | Notes                                                                                            |
| -------------------------------------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------ |
| `GET /dashboard`                                                                       | `dashboard`                       | Onboarding checklist and counters                                                                |
| `GET /profile/setup`, `GET /settings/discovery-profile`, `PUT /discovery-profile`      | `discovery-profile.*`             | Profile wizard / editing (`DiscoveryProfileRequest`)                                             |
| `GET/POST/DELETE /consent`                                                             | `consent.*`                       | Show, grant (`accepted=true` required), withdraw (deletes biometric data)                        |
| `GET /photos`                                                                          | `photos.index`                    | Own photos with short-lived URLs                                                                 |
| `POST /photos`                                                                         | `photos.store`                    | `photo` file; consent required; `throttle:uploads`                                               |
| `POST /photos/{photo}/primary`, `POST /photos/{photo}/retry`, `DELETE /photos/{photo}` | `photos.*`                        | Owner only (`UserPhotoPolicy`)                                                                   |
| `GET /media/photos/{photo}/{thumb                                                      | full}`                            | `media.photo`                                                                                    | Signed, expiring, bound to the viewer's account |
| `GET /matches`                                                                         | `matches.index`                   | Filters: `country`, `min_age`, `max_age`, `hide_viewed`, `sort=similarity                        | newest`, `cursor`; `throttle:matches`           |
| `GET /matches/{user}`                                                                  | `matches.show`                    | Only for current matches or unlocked profiles                                                    |
| `GET /matches/{user}/unlock`, `POST /matches/{user}/unlock`                            | `unlocks.create`, `unlocks.store` | Checkout summary; create payment and redirect to the hosted checkout (no client-supplied amount) |
| `GET /unlocked`                                                                        | `unlocks.index`                   | Unlocked profiles                                                                                |
| `GET /payments`, `GET /payments/{payment}/return`                                      | `payments.*`                      | History; return page verifies with the provider server-side                                      |
| `GET /messages`, `GET /messages/{conversation}`, `POST /messages/{conversation}`       | `messages.*`                      | Participants only; `throttle:messages`                                                           |
| `POST /users/{user}/conversation`                                                      | `conversations.store`             | Requires an active unlock and the recipient accepting messages                                   |
| `POST/DELETE /users/{user}/block`, `POST /users/{user}/report`                         | `users.*`                         | Block / unblock / report (`reason`, `details`, optional `message_id`)                            |
| `GET/PUT /settings/privacy`                                                            | `privacy.*`                       | Discoverability, photo and per-field visibility                                                  |
| `/admin/*`                                                                             | `admin.*`                         | `can:access-admin` (administrators only)                                                         |
| `/horizon`                                                                             |                                   | Administrators only                                                                              |

### Profile field visibility

Each field (`display_name`, `age`, `gender`, `country`, `city`, `bio`,
`interests`, `languages`, `contact`) is `public` (visible to matches), `unlocked`
(after a paid unlock) or `hidden`. Photos are `matches`, `unlocked` or `private`.
`App\Services\Profiles\ProfilePresenter` is the only code that serialises
another member's profile; locked values are never included in a response, and
the date of birth is never sent (only the age, when permitted).
