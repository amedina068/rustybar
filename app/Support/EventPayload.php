<?php

namespace App\Support;

use InvalidArgumentException;
use JsonException;

/**
 * The codec of the events.payload column: the normalized event as JSON,
 * compressed with gzip. The Rust ingest writes the column with the same
 * format (ingest-core payload module). docs/event-model.md describes the
 * JSON.
 */
final class EventPayload
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * The JSON text of the event, before compression.
     *
     * @param  array<string, mixed>  $event
     */
    public static function json(array $event): string
    {
        return json_encode($event, self::JSON_FLAGS);
    }

    /**
     * The value of events.payload_size: the size of the JSON in bytes.
     *
     * @param  array<string, mixed>  $event
     */
    public static function size(array $event): int
    {
        return strlen(self::json($event));
    }

    /**
     * The bytes to write into events.payload.
     *
     * @param  array<string, mixed>  $event
     */
    public static function encode(array $event): string
    {
        $bytes = gzencode(self::json($event), 6);

        if ($bytes === false) {
            throw new InvalidArgumentException('gzip could not compress the event.');
        }

        return $bytes;
    }

    /**
     * The event from the bytes of events.payload. pdo_pgsql returns a bytea
     * column as a stream, and pdo_sqlite returns a string.
     *
     * @param  string|resource  $payload
     * @return array<string, mixed>
     */
    public static function decode(mixed $payload): array
    {
        if (is_resource($payload)) {
            rewind($payload);
            $payload = (string) stream_get_contents($payload);
        }

        if (! is_string($payload) || ! str_starts_with($payload, "\x1f\x8b")) {
            throw new InvalidArgumentException('The event payload is not gzip data.');
        }

        $json = @gzdecode($payload);

        if ($json === false) {
            throw new InvalidArgumentException('The event payload is not valid gzip data.');
        }

        try {
            $event = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('The event payload is not valid JSON.', 0, $exception);
        }

        if (! is_array($event) || array_is_list($event)) {
            throw new InvalidArgumentException('The event payload is not a JSON object.');
        }

        return $event;
    }

    /**
     * A stream with the encoded event. The database binds a stream as a
     * binary value (PDO::PARAM_LOB), so Postgres accepts the bytes.
     *
     * @param  array<string, mixed>  $event
     * @return resource
     */
    public static function stream(array $event)
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new InvalidArgumentException('PHP could not open a temporary stream.');
        }

        fwrite($stream, self::encode($event));
        rewind($stream);

        return $stream;
    }
}
