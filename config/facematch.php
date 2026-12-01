<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Private AI service
    |--------------------------------------------------------------------------
    |
    | The face-analysis microservice is only reachable on the private network
    | and authenticated with a shared bearer token.
    |
    */

    'ai' => [
        'url' => rtrim((string) env('AI_SERVICE_URL', 'http://127.0.0.1:8001'), '/'),
        'token' => env('AI_SERVICE_TOKEN'),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 30),
        'connect_timeout' => (int) env('AI_SERVICE_CONNECT_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Embedding model
    |--------------------------------------------------------------------------
    |
    | "dimensions" must match the vector column created by the migrations.
    | Changing the model requires re-processing photos, see the
    | "facematch:reprocess-embeddings" command.
    |
    */

    'embedding' => [
        'dimensions' => (int) env('FACE_EMBEDDING_DIMENSIONS', 128),
        'model_version' => env('FACE_MODEL_VERSION', 'sface-2021dec+yunet-2023mar'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Similarity matching
    |--------------------------------------------------------------------------
    |
    | Distances are cosine distances (1 - cosine similarity). The level
    | thresholds are upper bounds and are heuristics for the configured model:
    | they must be re-validated whenever the model changes. Results are shown
    | to users as qualitative levels only, never as probabilities.
    |
    */

    'matching' => [
        'limit' => (int) env('MATCHING_LIMIT', 60),
        'ef_search' => (int) env('MATCHING_HNSW_EF_SEARCH', 100),
        'cache_ttl' => (int) env('MATCHING_CACHE_TTL', 600),
        'levels' => [
            // Defaults for SFace, whose same-identity cut-off is a cosine
            // similarity of 0.363 (distance 0.637): unrelated faces typically
            // land around similarity 0.0-0.2 (distance 0.8-1.0).
            'very_similar' => (float) env('MATCHING_DISTANCE_VERY_SIMILAR', 0.60),
            'similar' => (float) env('MATCHING_DISTANCE_SIMILAR', 0.68),
            'moderate' => (float) env('MATCHING_DISTANCE_MODERATE', 0.75),
        ],
    ],

    'photos' => [
        'disk' => env('PHOTOS_DISK', 'local'),
        'max_kilobytes' => (int) env('PHOTOS_MAX_KILOBYTES', 8192),
        'max_per_user' => (int) env('PHOTOS_MAX_PER_USER', 5),
        'min_dimension' => (int) env('PHOTOS_MIN_DIMENSION', 320),
        'max_dimension' => (int) env('PHOTOS_MAX_DIMENSION', 8000),
        'normalized_max_side' => (int) env('PHOTOS_NORMALIZED_MAX_SIDE', 1600),
        'thumbnail_size' => (int) env('PHOTOS_THUMBNAIL_SIZE', 480),
        'url_ttl_minutes' => (int) env('PHOTOS_URL_TTL_MINUTES', 5),
        // "proxy": streamed by the app via a signed, viewer-bound route. "direct": the disk's own pre-signed URL.
        'url_strategy' => env('PHOTOS_URL_STRATEGY', 'proxy'),
        'uploads_per_hour' => (int) env('PHOTOS_UPLOADS_PER_HOUR', 10),
    ],

    'unlock' => [
        'default_price_minor' => (int) env('UNLOCK_PRICE_MINOR', 100),
        'default_currency' => env('UNLOCK_CURRENCY', 'USD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    |
    | "sandbox" is a local development gateway that never moves real money
    | and is refused in production. "stripe" uses Stripe hosted Checkout.
    |
    */

    'payments' => [
        'provider' => env('PAYMENT_PROVIDER', 'sandbox'),
        'pending_ttl_minutes' => (int) env('PAYMENT_PENDING_TTL_MINUTES', 30),
        'sandbox' => [
            'webhook_secret' => env('SANDBOX_WEBHOOK_SECRET'),
        ],
        'stripe' => [
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com'),
            'webhook_tolerance' => (int) env('STRIPE_WEBHOOK_TOLERANCE', 300),
        ],
    ],

    // Comma-separated proxy IPs/CIDRs (or "*") in front of the app.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'consent' => [
        'policy_version' => env('CONSENT_POLICY_VERSION', '2026-11-01'),
        'biometric_retention_days' => (int) env('BIOMETRIC_RETENTION_DAYS', 0),
    ],

    'legal' => [
        'terms_version' => env('TERMS_VERSION', '2026-11-01'),
        'privacy_version' => env('PRIVACY_VERSION', '2026-11-01'),
    ],

    'messaging' => [
        'messages_per_minute' => (int) env('MESSAGING_PER_MINUTE', 20),
        'new_conversations_per_day' => (int) env('MESSAGING_NEW_CONVERSATIONS_PER_DAY', 20),
        'max_length' => (int) env('MESSAGING_MAX_LENGTH', 2000),
    ],

    'abuse' => [
        'match_views_per_minute' => (int) env('ABUSE_MATCH_VIEWS_PER_MINUTE', 60),
        'reports_per_day' => (int) env('ABUSE_REPORTS_PER_DAY', 20),
        'unlock_attempts_per_hour' => (int) env('ABUSE_UNLOCK_ATTEMPTS_PER_HOUR', 30),
    ],

];
