# FaceMatch

FaceMatch is a consent-based people-discovery platform. Registered adults who
explicitly opt in upload a photo of themselves; a private AI service turns the
face into an embedding; PostgreSQL + pgvector finds other opted-in members who
look similar. Members can see permitted match photos for free and pay a small
one-time fee to unlock the profile details the other person chose to share,
then message them in the app.

FaceMatch only ever compares photos of **registered members who have given
explicit biometric consent**. It does not scrape photos, does not identify
people who are not members, offers no "search by arbitrary photo" API, and
does not infer race, ethnicity, health, sexual orientation, religion or any
other sensitive attribute.

- [Architecture](#architecture)
- [Quick start with Docker](#quick-start-with-docker)
- [Local development without Docker](#local-development-without-docker)
- [Configuration](#configuration)
- [AI model and similarity matching](#ai-model-and-similarity-matching)
- [Payments](#payments)
- [Privacy and biometric data](#privacy-and-biometric-data)
- [Administration](#administration)
- [Testing](#testing)
- [Production deployment](#production-deployment)
- [Project status and known limitations](#project-status-and-known-limitations)
- API reference: [docs/API.md](docs/API.md)

## Architecture

```
Browser ──HTTPS──> Nginx ──> Laravel 13 (php-fpm)  ── Inertia v3 + Vue 3 + TypeScript
                                │  │  │
                 PostgreSQL 17 ─┘  │  └─ S3-compatible storage (private photos)
                 + pgvector        │
                                   └─ Redis ── Horizon workers ──private HTTP──> AI service
                                                                                (FastAPI + OpenCV)
```

| Part       | Technology                                                                                            | Responsibility                                                                          |
| ---------- | ----------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| Web app    | Laravel 13, PHP 8.5, Fortify, Inertia v3, Vue 3, TypeScript, Tailwind 4, shadcn-vue (reka-ui), Lucide | Source of truth for users, profiles, consent, payments, unlocks, messaging, permissions |
| Database   | PostgreSQL 17 + pgvector 0.8                                                                          | Relational data, 128-d embeddings, HNSW cosine index                                    |
| Queue      | Redis + Laravel Horizon                                                                               | Photo processing, match refresh, duplicate-payment refunds                              |
| AI service | Python 3.12, FastAPI, OpenCV YuNet + SFace (ONNX)                                                     | Face detection and embedding only. No accounts, no storage, no database                 |
| Storage    | S3 / MinIO (private bucket) or local private disk                                                     | Normalised photos and thumbnails                                                        |
| Payments   | `PaymentGatewayInterface` with Stripe Checkout and a local sandbox gateway                            | Hosted checkout, signed webhooks, refunds                                               |

### Code layout

```
app/
  Contracts/            FaceAnalysisClient, PaymentGatewayInterface
  Enums/                Statuses, roles, visibility levels, similarity levels
  Http/Controllers/     Thin controllers (member area, Admin/, Settings/)
  Http/Middleware/      active account, completed profile, biometric consent
  Http/Requests/        Form Requests (all validation)
  Jobs/                 ProcessPhotoJob, RefreshMatchesJob, RefundDuplicatePaymentJob
  Models/               Eloquent models (UUID keys)
  Policies/             Photo, conversation and payment ownership
  Services/
    Ai/                 HTTP client for the AI service (validates every embedding)
    Matching/           MatchingService (pgvector search), MatchEligibility
    Payments/           PaymentService (state machine), gateways
    Photos/             Upload sanitising, storage, AI processing
    Privacy/            Consent grant/withdrawal, account deletion
    Profiles/           ProfilePresenter: the only place profile data leaves the server
    Messaging/, Moderation/, Unlocks/, Settings/, Audit/
ai-service/             Python microservice (own README, tests and Dockerfile)
resources/js/           Vue pages, components and layouts
tests/Feature/          Pest/PHPUnit feature tests against real PostgreSQL + pgvector
```

### How a photo becomes matches

1. `POST /photos`: the upload is validated by content (JPEG/PNG/WebP magic
   bytes, dimensions, size), decoded and **re-encoded** as JPEG (this strips
   EXIF/GPS and any trailing payload), resized, thumbnailed and stored on the
   private disk. A `ProcessPhotoJob` is queued and the request returns.
2. The job (queue `photos`) sends the normalised image to the AI service with
   a bearer token. Without active consent it does nothing.
3. The AI service detects faces, rejects ambiguous multi-face images and
   low-quality faces, aligns the face and returns an L2-normalised 128-d SFace
   embedding with its `model_version`.
4. Laravel refuses malformed, zero, wrong-dimension or wrong-model embeddings
   (retrying instead), stores valid ones in `face_embeddings` and recomputes
   `is_searchable`.
5. `RefreshMatchesJob` (queue `matching`) runs an HNSW nearest-neighbour query
   and stores the results in `matching_results` for both users.

## Quick start with Docker

Requirements: Docker with Compose v2, about 4 GB free RAM.

```bash
docker compose up --build
```

Then open <http://localhost:8080>.

| Account                | Password   | Notes                              |
| ---------------------- | ---------- | ---------------------------------- |
| `admin@facematch.test` | `password` | Administrator                      |
| `demo@facematch.test`  | `password` | Demo member with synthetic matches |

The stack starts Nginx, php-fpm (migrates and seeds on start), Horizon, the
scheduler, the AI service, PostgreSQL + pgvector, Redis, MinIO (+ a job that
creates the private bucket) and Mailpit (<http://localhost:8025>, all
outgoing mail incl. verification emails). Horizon is at `/horizon` for
administrators.

The demo members are **synthetic**: their "photos" are generated abstract
gradients (no faces) and their embeddings are random vectors clustered so the
UI has something to show. They only exist in `APP_ENV=local`. Real matching
happens for photos you upload, which go through the real AI model.

`.env.docker` holds development-only secrets for this stack. Never reuse them.

> The Docker files were written for this project but, at the time of writing,
> had not been built on the development machine (it had no Docker). Expect to
> fix small issues on first build.

## Local development without Docker

Requirements:

| Tool       | Version                        | Notes                                                                                                                                                                 |
| ---------- | ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP        | 8.3+ (8.5 used in development) | Extensions: `pdo_pgsql`, `gd`, `intl`, `exif`, `fileinfo`, `mbstring`, `openssl`, `zip`, `sodium`; `redis` and `pcntl` for Horizon (Horizon itself needs Linux/macOS) |
| Composer   | 2.x                            |                                                                                                                                                                       |
| Node.js    | 22+                            | npm                                                                                                                                                                   |
| PostgreSQL | 15+ with pgvector 0.8+         | `CREATE EXTENSION vector` is run by the migrations; the DB user needs permission to create it (or create it beforehand as a superuser)                                |
| Python     | 3.12                           | For the AI service                                                                                                                                                    |
| Redis      | 7                              | Optional locally: `QUEUE_CONNECTION=database` and `CACHE_STORE=database` work without it                                                                              |

```bash
# 1. Web application
composer install
cp .env.example .env
php artisan key:generate
# edit .env: DB_*, AI_SERVICE_TOKEN (any long random string)
php artisan migrate --seed
npm install

# 2. AI service (separate terminal)
cd ai-service
python -m venv .venv
.venv/bin/pip install -r requirements-dev.txt     # Windows: .venv\Scripts\pip
.venv/bin/python scripts/download_models.py        # downloads + verifies SHA-256
AI_SERVICE_TOKEN=<same token as Laravel> .venv/bin/python -m uvicorn app.main:create_app --factory --host 127.0.0.1 --port 8001

# 3. Run the app (web server, queue worker, logs and Vite)
composer run dev
```

Open <http://localhost:8000>. With `MAIL_MAILER=log`, verification links are
written to `storage/logs/laravel.log`.

Wayfinder route helpers in `resources/js/{routes,actions}` are generated by the
Vite plugin. To regenerate by hand use `php artisan wayfinder:generate --with-form`
(the `--with-form` flag is required: the starter-kit forms use `.form()` helpers).

Installing pgvector: most Linux distributions package it (`postgresql-17-pgvector`),
Homebrew has `pgvector`, and on Windows conda-forge provides
`postgresql` + `pgvector` builds (`micromamba create -c conda-forge postgresql pgvector`).

## Configuration

All configuration is in environment variables; see `.env.example` for the
full commented list and `config/facematch.php` for defaults. The important ones:

| Variable                                                    | Purpose                                                                                                                                                             |
| ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `AI_SERVICE_URL`, `AI_SERVICE_TOKEN`                        | Private AI service location and shared bearer token (must equal the service's `AI_SERVICE_TOKEN`)                                                                   |
| `FACE_MODEL_VERSION`, `FACE_EMBEDDING_DIMENSIONS`           | Must match the AI service; dimensions are fixed in the vector column by the migration                                                                               |
| `MATCHING_DISTANCE_VERY_SIMILAR` / `_SIMILAR` / `_MODERATE` | Upper bounds (cosine distance) of the similarity levels; anything beyond `_MODERATE` is not a match                                                                 |
| `MATCHING_LIMIT`, `MATCHING_HNSW_EF_SEARCH`                 | Neighbours stored per user; HNSW search breadth                                                                                                                     |
| `PHOTOS_DISK`                                               | `local` (private `storage/app/private`) or `s3`                                                                                                                     |
| `PHOTOS_URL_STRATEGY`, `PHOTOS_URL_TTL_MINUTES`             | `proxy` (default): photos are streamed by the app through signed, 5-minute URLs bound to the viewer's account. `direct`: the storage provider's own pre-signed URLs |
| `PAYMENT_PROVIDER`                                          | `sandbox` (local only) or `stripe`                                                                                                                                  |
| `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`                    | Stripe API key and webhook signing secret                                                                                                                           |
| `UNLOCK_PRICE_MINOR`, `UNLOCK_CURRENCY`                     | Defaults; administrators override them in Admin → Settings                                                                                                          |
| `CONSENT_POLICY_VERSION`                                    | Default consent policy version (overridable in Admin → Settings)                                                                                                    |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`                             | First administrator created by `php artisan db:seed` outside local                                                                                                  |

## AI model and similarity matching

**Models** (downloaded at build time, never committed):

| Role           | Model                                                  | Upstream licence |
| -------------- | ------------------------------------------------------ | ---------------- |
| Face detection | OpenCV Zoo YuNet `face_detection_yunet_2023mar.onnx`   | MIT              |
| Face embedding | OpenCV Zoo SFace `face_recognition_sface_2021dec.onnx` | Apache-2.0       |

> **Before production you must verify** the licences of both model files _and
> the terms of the datasets they were trained on_ for commercial biometric use
> in your jurisdictions, and run your own **accuracy, demographic-bias and
> false-match-rate evaluation** on data representative of your users. No such
> evaluation ships with this repository. See `ai-service/README.md`.

**Search.** Embeddings are unit vectors compared by cosine distance
(`<=>`) in pgvector. Only embeddings flagged `is_searchable` are in the partial
HNSW index (`vector_cosine_ops`, default `m=16, ef_construction=64`), and the
flag is recalculated by `MatchEligibility` whenever anything that affects
discoverability changes: consent, email verification, profile completion,
suspension, the "discoverable" setting, the primary photo or the model version.
Blocks in either direction are excluded in the query itself, and stored results
are re-checked at read time. HNSW was chosen over IVFFlat because it needs no
training data and keeps recall stable as the table grows. Iterative index scans
(`hnsw.iterative_scan = strict_order`, pgvector 0.8) keep filtered queries from
returning too few rows. Measured on the development laptop: a top-60 query over
20,000 vectors used the index and took about 3 ms.

**Similarity levels.** Distances are shown to members only as _Very similar_,
_Similar_ or _Moderate similarity_, never as a percentage or a probability that
two people are related. The default bounds (0.60 / 0.68 / 0.75) are
**uncalibrated starting points** for SFace, whose commonly cited same-identity
threshold is a cosine similarity of 0.363 (distance 0.637); unrelated faces
typically fall around distance 0.8–1.0. Calibrate them on your own consented
data, using `php artisan facematch:similarity-report`, which prints a histogram
of nearest-match distances without exposing any embedding or user.

**Changing the model.** Deploy the new AI service with a new `AI_MODEL_VERSION`,
set `FACE_MODEL_VERSION` (and `FACE_EMBEDDING_DIMENSIONS` plus a migration if the
size changes), then run `php artisan facematch:reprocess-embeddings`. Old
embeddings drop out of search immediately and each photo is re-embedded in the
background.

## Payments

- `PaymentGatewayInterface` (`createPayment`, `verifyPayment`, `processWebhook`,
  `refundPayment`, `getPaymentStatus`) is implemented by `StripeGateway`
  (Stripe hosted Checkout over the REST API, no SDK dependency) and
  `SandboxGateway`. Add a provider by implementing the interface and
  registering it in `PaymentGatewayManager`.
- The price is always computed on the server from settings; nothing in the
  request body affects it.
- A profile is unlocked **only** when the backend receives a signature-verified
  webhook (or itself asks the provider and gets "paid"). The checkout return
  page is never trusted.
- Payment state machine: `pending → processing → succeeded | failed`,
  `succeeded → refunded` (a provider-confirmed capture can also follow an
  earlier local expiry). Every transition is audited.
- Webhooks are de-duplicated by `(provider, event_id)`; unlock creation runs
  under a per-pair Postgres advisory lock with unique constraints as a second
  line of defence. If two payments for the same profile both succeed, the
  second is refunded automatically.
- Unlocks are permanent; they are revoked by a refund, and disappear with the
  account if either person deletes it.

**Sandbox.** With `PAYMENT_PROVIDER=sandbox` (refused when `APP_ENV=production`),
checkout sends you to a clearly labelled test page where you approve or decline;
the page then delivers an HMAC-signed webhook through the same code path as a
real provider. No money moves.

**Stripe.** Set `PAYMENT_PROVIDER=stripe`, `STRIPE_SECRET` and
`STRIPE_WEBHOOK_SECRET`, and create a webhook endpoint at
`https://<your-domain>/webhooks/payments/stripe` for
`checkout.session.completed`, `checkout.session.async_payment_succeeded`,
`checkout.session.async_payment_failed`, `checkout.session.expired` and
`charge.refunded`. The integration is covered by tests against faked HTTP
responses only; **it has not been run against Stripe's API** yet. Test it in
Stripe test mode before going live.

**Merchant eligibility.** Stripe does not support merchants based in every
country (Algeria, for example, was not a supported Stripe merchant country at
the time of writing). Check the current eligibility, payout and
business-category rules of your chosen provider for your country, currency and
this business model (dating/people discovery is a restricted category for some
providers) before launch, and implement the matching gateway if needed. Card
data never touches FaceMatch: payment happens on the provider's hosted page.

## Privacy and biometric data

- **Explicit opt-in.** Nothing is sent to the AI service until the member ticks
  an unchecked consent box on a screen explaining embeddings, purpose, matching,
  visibility, retention, withdrawal and deletion. Consent status, timestamp,
  policy version and withdrawal time are stored in `user_consents`.
- **Withdrawal** immediately deletes the member's embeddings and all match
  results involving them, removes them from the index and caches, and records
  `biometric_data_deleted_at`, which is shown back to the member. Photos stay
  (the member can delete them) and are not processed again without new consent.
- **Account deletion** removes the profile, photos (database rows and files),
  embeddings, matches, unlocks, conversations, consents, sessions and
  notifications. Payment rows are kept for accounting with the user link
  nulled.
- **Retention.** Embeddings exist only while consent is active and the photo
  exists; there is no backup copy in the application. (`BIOMETRIC_RETENTION_DAYS`
  is reserved and currently unused.)
- **Private storage.** Photos live on a private disk/bucket; members only ever
  get 5-minute signed URLs, bound to their own account, and only for photos the
  owner allowed them to see. Profile fields are filtered server-side by
  `ProfilePresenter` according to the owner's per-field visibility (public /
  after unlock / never) and the viewer's unlock state, so locked data is never
  sent to the browser. Exact dates of birth are never exposed; contact details
  are encrypted at rest.
- **Logging.** Embeddings, image bytes, photo paths and tokens are never logged
  by either service; the admin UI shows processing metadata only.
- **Abuse prevention.** Per-user rate limits on uploads, match browsing,
  checkouts, messages, new conversations and reports; duplicate-message spam
  detection; blocking (mutual exclusion from matching and messaging); reporting
  of profiles and received messages; accounts reported by several people in a
  week are flagged in the audit log; suspension signs the user out everywhere.

Legal texts in `resources/js/pages/legal/` are **templates** and must be reviewed
by counsel for your jurisdictions (GDPR art. 9, BIPA and similar laws treat face
embeddings as biometric data).

## Administration

Administrators (role `administrator`) get `/admin`: statistics, users
(search, suspend with reason, reinstate), reports (profiles and messages),
payments (refund), unlocks, AI processing jobs and failed queue jobs (retry),
and settings (unlock price, currencies, terms/privacy/consent policy versions).
Queue monitoring is Horizon at `/horizon`. No admin screen shows photos or
embeddings. Admin actions are written to `audit_logs`.

## Testing

```bash
php artisan test                    # Laravel suite (needs PostgreSQL + pgvector)
cd ai-service && python -m pytest   # AI service suite (needs the downloaded models)
```

The Laravel suite runs against a real PostgreSQL database (`facematch_testing`,
see `phpunit.xml`) because similarity search is tested with real pgvector
queries over embeddings of exactly known cosine distance. The AI service is
mocked with `Http::fake()` in Laravel tests, except the opt-in end-to-end group,
which uploads real portraits through the whole pipeline to a running AI service:

```bash
FACEMATCH_E2E_AI_URL=http://127.0.0.1:8001 FACEMATCH_E2E_AI_TOKEN=<token> php artisan test --group=e2e
```

Covered: registration, login, email verification, 2FA, profile completion and
validation, photo validation (fake/corrupted/oversized/undersized/duplicate
files, EXIF stripping), consent enforcement, AI failures and invalid
embeddings, embedding storage, similarity ranking and every matching exclusion,
blocking, profile and photo privacy before/after unlocking, signed photo URLs,
payment success/failure, duplicate and forged webhooks, duplicate unlock
prevention, refunds, Stripe signature verification, messaging authorisation and
anti-spam, reporting, consent withdrawal, account deletion and admin
authorisation. CI (`.github/workflows/tests.yml`) runs both suites.

## Production deployment

The same image runs the web app (php-fpm), Horizon and the scheduler; build it
with `docker build --target app .` and the Nginx front end with `--target web`.
The AI service has its own image (`ai-service/Dockerfile`).

1. **Infrastructure:** managed PostgreSQL 15+ with pgvector, Redis, a private
   S3 bucket (block all public access), an SMTP/API mail provider, TLS
   termination (load balancer or Nginx with certificates).
2. **Network:** expose only the web tier over HTTPS. Keep the AI service,
   database and Redis on a private network; the AI service needs no inbound
   internet access and no outbound access at runtime.
3. **Environment:** `APP_ENV=production`, `APP_DEBUG=false`, a fresh `APP_KEY`,
   `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `TRUSTED_PROXIES`,
   `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`,
   `PHOTOS_DISK=s3`, a long random `AI_SERVICE_TOKEN` shared with the AI
   service, `PAYMENT_PROVIDER=stripe` (or your provider) with its secrets,
   `ADMIN_EMAIL`/`ADMIN_PASSWORD` for the first seed, real mail settings.
4. **Release:** run one container with `RUN_MIGRATIONS=true` (and
   `RUN_SEEDERS=true` on first deploy), the rest without. The entrypoint caches
   config, routes and events outside `local`.
5. **Processes:** web (php-fpm + Nginx, scale horizontally), `php artisan horizon`
   (queues `default, photos, matching, payments`; scale workers with AI
   capacity), exactly one `php artisan schedule:work` (or cron
   `* * * * * php artisan schedule:run`), and N AI service replicas behind an
   internal load balancer (each is stateless; about 60 ms per image on a laptop CPU).
6. **Before launch:** model licence and bias/false-match evaluation, threshold
   calibration, payment provider eligibility, legal review of the consent text,
   terms and privacy policy, error monitoring (e.g. Sentry/Nightwatch) and
   backups (embeddings are derived data and can be regenerated from photos only
   while consent is active).

Laravel Cloud also works for the PHP side (it provides Postgres, Redis, queues
and object storage); the AI service then runs on any private container host.

## Project status and known limitations

- Verified on the development machine (Windows, PHP 8.5, PostgreSQL 16 +
  pgvector 0.8.6, Python 3.12): the Laravel test suite, the AI service test
  suite, and the end-to-end group against the live AI service.
- Not verified: Docker builds/compose stack, Stripe against the real API,
  Horizon (needs `pcntl`, unavailable on Windows; the plain queue worker was
  used), and the UI in a real browser.
- Similarity thresholds are uncalibrated; see above.
- Messaging refreshes by polling (no websockets) to keep the stack small.
