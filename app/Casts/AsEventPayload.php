<?php

namespace App\Casts;

use App\Support\EventPayload;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads events.payload as the normalized event array. A write sets
 * payload and payload_size together. In production only the Rust ingest
 * writes events, so Laravel writes the column only in factories and tests.
 *
 * @implements CastsAttributes<array<string, mixed>, array<string, mixed>>
 */
class AsEventPayload implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return $value === null ? null : EventPayload::decode($value);
    }

    /**
     * @param  array<string, mixed>|null  $value
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$key => null];
        }

        return [
            $key => EventPayload::stream($value),
            'payload_size' => EventPayload::size($value),
        ];
    }
}
