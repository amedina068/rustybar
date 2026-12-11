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
