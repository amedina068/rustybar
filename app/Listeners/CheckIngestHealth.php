<?php

namespace App\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Makes /up fail when the Rust ingest does not answer.
 *
 * Laravel dispatches DiagnosingHealth on each request to /up. An exception
 * here makes /up answer 500. The check runs only when
 * RUSTYBAR_INGEST_HEALTH_URL is set (the Docker image sets it) and
 * RUSTYBAR_INGEST is not false.
 */
class CheckIngestHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        $url = config('rustybar.ingest.health_url');

        if (! config('rustybar.ingest.enabled') || blank($url)) {
            return;
        }

        try {
            $response = Http::connectTimeout(1)->timeout(2)->acceptJson()->get((string) $url);
        } catch (ConnectionException) {
            throw new RuntimeException("The ingest does not answer at {$url}.");
        }

        if (! $response->successful() || $response->json('status') !== 'ok') {
            throw new RuntimeException("The ingest is not healthy. {$url} answered with HTTP {$response->status()}.");
        }
    }
}
