<?php

namespace Tests\Unit\Support;

use App\Support\EventPayload;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The events.payload column holds the normalized event as gzip-compressed
 * JSON. docs/event-model.md describes the format.
 */
class EventPayloadTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function event(): array
    {
        return [
            'event_id' => '0f8fad5b-d9cb-469f-a165-70867728950e',
            'timestamp' => '2026-12-11T10:00:00.000000Z',
            'received_at' => '2026-12-11T10:00:01.000000Z',
            'platform' => 'php',
            'level' => 'error',
            'message' => ['formatted' => 'Café ünïcode / slash'],
            'source' => ['protocol' => 'sentry', 'endpoint' => 'envelope'],
        ];
    }

    public function test_encode_writes_gzip_that_decode_reads(): void
    {
        $bytes = EventPayload::encode($this->event());

        $this->assertSame("\x1f\x8b", substr($bytes, 0, 2), 'The payload must start with the gzip magic bytes.');
        $this->assertSame($this->event(), EventPayload::decode($bytes));
    }

    public function test_size_is_the_length_of_the_json_before_compression(): void
    {
        $json = EventPayload::json($this->event());

        $this->assertSame(strlen($json), EventPayload::size($this->event()));
        $this->assertSame($json, gzdecode(EventPayload::encode($this->event())));
        $this->assertStringContainsString('Café', $json, 'The JSON keeps UTF-8 characters.');
        $this->assertStringContainsString('ünïcode / slash', $json, 'The JSON does not escape slashes.');
    }

    public function test_decode_reads_a_stream(): void
    {
        // pdo_pgsql returns a bytea column as a stream.
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, EventPayload::encode($this->event()));

        $this->assertSame($this->event(), EventPayload::decode($stream));
        $this->assertSame($this->event(), EventPayload::decode($stream), 'A second read rewinds the stream.');
    }

    public function test_decode_reads_the_payload_that_the_rust_ingest_wrote(): void
    {
        $expected = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/events/message-only.json'), true);
        $bytes = (string) file_get_contents(__DIR__.'/../../fixtures/payload/message-only.rust.json.gz');

        $this->assertSame($expected, EventPayload::decode($bytes));
    }

    public function test_decode_refuses_bytes_that_are_not_gzip(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EventPayload::decode('{"event_id": "not compressed"}');
    }

    public function test_decode_refuses_gzip_that_is_not_a_json_object(): void
    {
        $this->expectException(InvalidArgumentException::class);

        EventPayload::decode(gzencode('[1, 2, 3]'));
    }
}
