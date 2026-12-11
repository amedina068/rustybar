<?php

namespace App\Support\Instance;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The last time that the queue worker and the scheduler did work.
 *
 * The scheduler writes its own beat each minute and dispatches
 * `RecordQueueHeartbeat`, which a queue worker writes. `rustybar:status` and
 * `rustybar:doctor` read the two values.
 *
 * The values live in the cache. The Docker image uses the database cache, so
 * the web, worker and scheduler processes share them. rustybar has no
 * settings table, and a heartbeat needs no migration.
 */
class Heartbeats
{
    public const QUEUE = 'rustybar:heartbeat:queue';

    public const SCHEDULER = 'rustybar:heartbeat:scheduler';

    /** A beat older than this many seconds is stale. */
    public const STALE_AFTER_SECONDS = 300;

    public static function beat(string $key): void
    {
        Cache::forever($key, now()->toIso8601String());
    }

    public static function last(string $key): ?CarbonImmutable
    {
        try {
            $value = Cache::get($key);
        } catch (Throwable) {
            return null;
        }

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    public static function isFresh(?CarbonImmutable $at): bool
    {
        return $at !== null && $at->greaterThan(now()->subSeconds(self::STALE_AFTER_SECONDS));
    }
}
