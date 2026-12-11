<?php

return [

    /*
    |--------------------------------------------------------------------------
    | The Rust ingest
    |--------------------------------------------------------------------------
    |
    | The Docker image runs rustybar-ingest on 127.0.0.1:8081 and sets
    | RUSTYBAR_INGEST_HEALTH_URL. Then /up also fails when the ingest does not
    | answer. Set RUSTYBAR_INGEST=false when another container runs the ingest.
    |
    */

    'ingest' => [
        'enabled' => (bool) env('RUSTYBAR_INGEST', true),
        'health_url' => env('RUSTYBAR_INGEST_HEALTH_URL'),

        // The spool of the ingest. rustybar:doctor and get-ingest-health read
        // its size. The ingest answers 429 when the spool is larger than the
        // limit. These names must match the variables of the ingest.
        'spool_path' => env('RUSTYBAR_SPOOL_DIR', '/data/spool'),
        'spool_max_bytes' => (int) env('RUSTYBAR_SPOOL_MAX_BYTES', 1024 * 1024 * 1024),
    ],

    /*
    |--------------------------------------------------------------------------
    | The REST API
    |--------------------------------------------------------------------------
    |
    | The requests that each user can send to /api/v1 in one minute.
    |
    */

    'api' => [
        'rate_limit' => (int) env('RUSTYBAR_API_RATE_LIMIT', 300),
    ],

];
