<?php

return [

    'decrypt_private_key_path' => env('LICENSE_DECRYPT_PRIVATE_KEY_PATH', storage_path('keys/license-decrypt-private.rsa')),

    'sign_private_key_path' => env('LICENSE_SIGN_PRIVATE_KEY_PATH', storage_path('keys/license-sign-private.rsa')),

    /*
    | Public half of the sign keypair (same file shipped to client as license-verification-public.rsa).
    | Required for POST /api/license/heartbeat to verify stored tokens server-side.
    */
    'verification_public_key_path' => env('LICENSE_VERIFICATION_PUBLIC_KEY_PATH', base_path('client-keys/license-verification-public.rsa')),

    'request_hmac_secret' => env('LICENSE_REQUEST_HMAC_SECRET'),

    'require_request_hmac' => (bool) env('LICENSE_REQUIRE_REQUEST_HMAC', false),

    /*
    | Comma-separated app origins (scheme+host) allowed to call POST /api/license/verify.
    | Empty = any origin accepted (OK for locked-down dev only). Production: set to your EDZero URLs
    | (e.g. https://edzero.co.id,https://www.edzero.co.id) so activations cannot be minted for random hosts.
    */
    'allowed_app_urls' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('LICENSE_ALLOWED_APP_URLS', ''))
    ))),

    'verify_max_attempts_per_minute' => max(1, (int) env('LICENSE_VERIFY_MAX_ATTEMPTS_PER_MINUTE', 30)),

    'heartbeat_max_attempts_per_minute' => max(1, (int) env('LICENSE_HEARTBEAT_MAX_ATTEMPTS_PER_MINUTE', 60)),

    'generate_max_attempts_per_minute' => max(1, (int) env('LICENSE_GENERATE_MAX_ATTEMPTS_PER_MINUTE', 20)),

    // Used only by DatabaseSeeder to set the first admin user's admin_api_key_hash (plaintext once, stored as SHA-256).
    // API auth resolves users via X-License-Admin-Key → users.admin_api_key_hash.
    'admin_api_key' => env('LICENSE_ADMIN_API_KEY'),

    'clock_skew_seconds' => (int) env('LICENSE_CLOCK_SKEW_SECONDS', 120),

    'token_ttl_seconds' => (int) env('LICENSE_TOKEN_TTL_SECONDS', 86400),
    'verify_url_hint' => env('LICENSE_VERIFY_URL_HINT', 'https://license.example.com/api/license/verify'),
    'activation_url_hint' => env('LICENSE_ACTIVATION_URL_HINT', 'https://app.example.com'),
    'plan_max_activations' => [
        'TRIAL' => (int) env('LICENSE_PLAN_TRIAL_MAX_ACTIVATIONS', 1),
        'STD' => (int) env('LICENSE_PLAN_STD_MAX_ACTIVATIONS', 1),
        'PRO' => (int) env('LICENSE_PLAN_PRO_MAX_ACTIVATIONS', 3),
        'ENT' => (int) env('LICENSE_PLAN_ENT_MAX_ACTIVATIONS', 10),
    ],
    'default_activation_policy' => env('LICENSE_DEFAULT_ACTIVATION_POLICY', 'block_new'),

    /*
    | APP_ENV values (lowercase) treated as "production" for activation quotas.
    | Quotas are enforced per bucket: each bucket allows up to max_activations distinct devices.
    | Non-listed values (local, staging, etc.) use the nonprod bucket — no prod URL required upfront.
    */
    'production_environment_names' => array_values(array_unique(array_filter(array_map(
        static fn (string $s): string => strtolower(trim($s)),
        explode(',', (string) env('LICENSE_PRODUCTION_ENVIRONMENTS', 'production,prod,prd'))
    )))),
];
