<?php

return [
    /*
    |--------------------------------------------------------------------------
    | ePBX Operating Mode
    |--------------------------------------------------------------------------
    | Supported: "mock", "live". Always defaults to "mock" to prevent
    | accidental live calls without explicit admin configuration.
    */
    'mode' => env('EPBX_MODE', 'mock'),

    /*
    |--------------------------------------------------------------------------
    | Official ePBX REST API Base URL
    |--------------------------------------------------------------------------
    */
    'base_url' => rtrim((string) env('EPBX_BASE_URL', 'https://epbx.bd/api/v1'), '/'),

    /*
    |--------------------------------------------------------------------------
    | Allowed ePBX Hosts (SSRF Protection)
    |--------------------------------------------------------------------------
    */
    'allowed_hosts' => array_filter(array_map(
        'trim',
        explode(',', (string) env('EPBX_ALLOWED_HOSTS', 'epbx.bd,www.epbx.bd,api.epbx.bd,sandbox.epbx.bd'))
    )),

    /*
    |--------------------------------------------------------------------------
    | Fallback Environment Credentials (Prefer DB Encrypted Config)
    |--------------------------------------------------------------------------
    */
    'api_token' => env('EPBX_API_TOKEN', ''),
    'caller_id' => env('EPBX_CALLER_ID', ''),
    'webhook_base_url' => rtrim((string) env('EPBX_WEBHOOK_BASE_URL', env('APP_URL', 'http://localhost:8000')), '/'),
    'webhook_secret' => env('EPBX_WEBHOOK_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Throttling & Telephony Channel Capacity
    |--------------------------------------------------------------------------
    */
    'calls_per_minute' => (int) env('EPBX_CALLS_PER_MINUTE', 10),
    'max_concurrent_calls' => (int) env('EPBX_MAX_CONCURRENT_CALLS', 1),
    'http_timeout_seconds' => (int) env('EPBX_HTTP_TIMEOUT', 15),
    'connect_timeout_seconds' => (int) env('EPBX_CONNECT_TIMEOUT', 5),
    'stale_attempt_minutes' => (int) env('EPBX_STALE_ATTEMPT_MINUTES', 15),
];
