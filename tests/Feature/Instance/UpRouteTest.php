<?php

namespace Tests\Feature\Instance;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * /up is the health check of the Docker image. It also checks the Rust ingest
 * when RUSTYBAR_INGEST_HEALTH_URL is set, as in the image.
 */
class UpRouteTest extends TestCase
{
    public function test_up_answers_when_no_ingest_url_is_set(): void
    {
        config(['rustybar.ingest.health_url' => null]);
        Http::fake();

        $this->get('/up')->assertOk();
        Http::assertNothingSent();
    }

    public function test_up_answers_when_the_ingest_is_healthy(): void
    {
        config(['rustybar.ingest.health_url' => 'http://127.0.0.1:8081/healthz']);
        Http::fake(['127.0.0.1:8081/*' => Http::response(['status' => 'ok'])]);

        $this->get('/up')->assertOk();
    }

    public function test_up_fails_when_the_ingest_does_not_answer(): void
    {
        config(['rustybar.ingest.health_url' => 'http://127.0.0.1:8081/healthz']);
        Http::fake(['127.0.0.1:8081/*' => Http::response(['status' => 'fail'], 503)]);

        $this->get('/up')->assertServerError();
    }

    public function test_up_does_not_check_the_ingest_when_it_is_off(): void
    {
        config(['rustybar.ingest.health_url' => 'http://127.0.0.1:8081/healthz', 'rustybar.ingest.enabled' => false]);
        Http::fake();

        $this->get('/up')->assertOk();
        Http::assertNothingSent();
    }
}
