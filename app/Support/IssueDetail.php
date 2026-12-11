<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Issue;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The full view of an issue and one of its events. The issue page, the REST
 * API and the MCP tools use it, so all three show the same data.
 *
 * Each read of the payload goes through EventPayload (the Event cast). The
 * keys of the result:
 *
 * - `issue`: the columns of the issue and the assignee.
 * - `event`: the selected event (default: the latest event), or null when
 *   the issue has no stored event.
 * - `navigation`: the event ids of the older, newer, oldest and latest event.
 * - `exceptions`: the exception chain, the exception that the app raised
 *   last first. Each exception has its frames.
 * - `frames`: the frames of the first exception, or of the stack trace of a
 *   message. The most recent call is first.
 * - `breadcrumbs`: the breadcrumbs, oldest first.
 * - `tags`: the top values of each tag in the last 5,000 events.
 * - `user`, `request`, `contexts`: from the payload.
 * - `laravel`: the route, the queue job or the Artisan command of a Laravel
 *   event, or null.
 */
final class IssueDetail
{
    /**
     * The tag summary reads only the newest events of the issue, so the page
     * stays fast for an issue with millions of events.
     */
    public const TAG_SAMPLE_EVENTS = 5000;

    public const TOP_TAG_VALUES = 5;

    private const FRAME_KEYS = [
        'filename', 'abs_path', 'module', 'function', 'lineno', 'colno', 'in_app',
        'pre_context', 'context_line', 'post_context', 'vars',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function for(Issue $issue, ?Event $event = null): array
    {
        $issue->loadMissing('assignee:id,name,email');

        $event ??= $issue->events()->latest('id')->first();
        $payload = $event === null ? [] : self::payload($event);

        $exceptions = self::exceptions($payload);

        return [
            'issue' => self::issue($issue),
            'event' => $event === null ? null : self::event($event, $payload),
            'navigation' => $event === null ? null : self::navigation($issue, $event),
            'exceptions' => $exceptions,
            'frames' => $exceptions[0]['frames'] ?? self::frames($payload['stacktrace']['frames'] ?? []),
            'breadcrumbs' => self::breadcrumbs($payload['breadcrumbs'] ?? []),
            'tags' => self::tags($issue),
            'user' => self::object($payload['user'] ?? null),
            'request' => self::request($payload['request'] ?? null),
            'contexts' => self::object($payload['contexts'] ?? null) ?? [],
            'laravel' => LaravelContext::from($payload),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function issue(Issue $issue): array
    {
        return [
            'id' => $issue->id,
            'project_id' => $issue->project_id,
            'title' => $issue->title,
            'culprit' => $issue->culprit,
            'level' => $issue->level->value,
            'platform' => $issue->platform,
            'status' => $issue->status->value,
            'is_regression' => $issue->is_regression,
            'regressed_at' => self::time($issue->regressed_at),
            'resolved_at' => self::time($issue->resolved_at),
            'resolved_in_release' => $issue->resolved_in_release,
            'muted_until' => self::time($issue->muted_until),
            'first_seen' => self::time($issue->first_seen),
            'last_seen' => self::time($issue->last_seen),
            'times_seen' => $issue->times_seen,
            'users_seen' => $issue->users_seen,
            'first_release' => $issue->first_release,
            'last_release' => $issue->last_release,
            'assignee' => $issue->assignee === null ? null : [
                'id' => $issue->assignee->id,
                'name' => $issue->assignee->name,
                'email' => $issue->assignee->email,
            ],
        ];
    }

    public static function time(?CarbonInterface $time): ?string
    {
        return $time?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * The payload of the event. A broken payload gives an empty event, so
     * the page still shows the issue.
     *
     * @return array<string, mixed>
     */
    private static function payload(Event $event): array
    {
        try {
            return $event->payload ?? [];
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function event(Event $event, array $payload): array
    {
        $message = $payload['message'] ?? null;

        return [
            'id' => $event->id,
            'event_id' => $event->event_id,
            'received_at' => self::time($event->received_at),
            'occurred_at' => self::time($event->occurred_at),
            'environment' => $event->environment,
            'release' => $event->release,
            'level' => $event->level->value,
            'platform' => $event->platform,
            'user_id' => $event->user_id,
            'payload_size' => $event->payload_size,
            'message' => is_array($message) ? ($message['formatted'] ?? null) : null,
            'message_template' => is_array($message) ? ($message['message'] ?? null) : null,
            'transaction' => $payload['transaction'] ?? null,
            'server_name' => $payload['server_name'] ?? null,
            'logger' => $payload['logger'] ?? null,
            'dist' => $payload['dist'] ?? null,
            'fingerprint' => $payload['fingerprint'] ?? null,
            'tags' => self::object($payload['tags'] ?? null) ?? [],
            'extra' => self::object($payload['extra'] ?? null),
            'modules' => self::object($payload['modules'] ?? null),
            'sdk' => self::object($payload['sdk'] ?? null),
            'source' => self::object($payload['source'] ?? null),
        ];
    }

    /**
     * @return array{older: string|null, newer: string|null, oldest: string|null, latest: string|null}
     */
    private static function navigation(Issue $issue, Event $event): array
    {
        $events = fn () => Event::query()->where('issue_id', $issue->id);

        return [
            'older' => $events()->where('id', '<', $event->id)->orderByDesc('id')->value('event_id'),
            'newer' => $events()->where('id', '>', $event->id)->orderBy('id')->value('event_id'),
            'oldest' => $events()->orderBy('id')->value('event_id'),
            'latest' => $events()->orderByDesc('id')->value('event_id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private static function exceptions(array $payload): array
    {
        $values = $payload['exception']['values'] ?? [];

        if (! is_array($values)) {
            return [];
        }

        $exceptions = [];

        foreach (array_reverse($values) as $value) {
            if (! is_array($value)) {
                continue;
            }

            $exceptions[] = [
                'type' => $value['type'] ?? null,
                'value' => $value['value'] ?? null,
                'module' => $value['module'] ?? null,
                'mechanism' => self::object($value['mechanism'] ?? null),
                'frames' => self::frames($value['stacktrace']['frames'] ?? []),
            ];
        }

        return $exceptions;
    }

    /**
     * The frames with the most recent call first. The payload has the oldest
     * frame first.
     *
     * @return list<array<string, mixed>>
     */
    private static function frames(mixed $frames): array
    {
        if (! is_array($frames)) {
            return [];
        }

        $result = [];

        foreach (array_reverse($frames) as $frame) {
            if (! is_array($frame)) {
                continue;
            }

            $item = [];

            foreach (self::FRAME_KEYS as $key) {
                $item[$key] = $frame[$key] ?? null;
            }

            $item['in_app'] = (bool) ($frame['in_app'] ?? false);
            $item['pre_context'] = is_array($item['pre_context']) ? array_values($item['pre_context']) : [];
            $item['post_context'] = is_array($item['post_context']) ? array_values($item['post_context']) : [];
            $item['vars'] = self::object($item['vars']);

            $result[] = $item;
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function breadcrumbs(mixed $breadcrumbs): array
    {
        if (! is_array($breadcrumbs)) {
            return [];
        }

        $result = [];

        foreach ($breadcrumbs as $breadcrumb) {
            if (! is_array($breadcrumb)) {
                continue;
            }

            $result[] = [
                'timestamp' => $breadcrumb['timestamp'] ?? null,
                'type' => $breadcrumb['type'] ?? 'default',
                'category' => $breadcrumb['category'] ?? null,
                'message' => $breadcrumb['message'] ?? null,
                'level' => $breadcrumb['level'] ?? 'info',
                'data' => self::object($breadcrumb['data'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function request(mixed $request): ?array
    {
        if (! is_array($request) || $request === []) {
            return null;
        }

        $queryString = is_string($request['query_string'] ?? null) ? $request['query_string'] : null;
        $query = [];

        foreach (explode('&', (string) $queryString) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $query[] = [urldecode($key), urldecode($value)];
        }

        return [
            'method' => $request['method'] ?? null,
            'url' => $request['url'] ?? null,
            'query_string' => $queryString,
            'query' => $query,
            'headers' => self::object($request['headers'] ?? null) ?? [],
            'cookies' => self::object($request['cookies'] ?? null) ?? [],
            'data' => $request['data'] ?? null,
            'env' => self::object($request['env'] ?? null) ?? [],
        ];
    }

    /**
     * The top values of each tag in the newest events of the issue. The
     * environment and the release come from the event columns when the
     * ingest did not write them as tags.
     *
     * @return list<array{key: string, total: int, values: list<array{value: string, count: int, share: float}>}>
     */
    public static function tags(Issue $issue): array
    {
        $sample = fn () => Event::query()
            ->where('issue_id', $issue->id)
            ->orderByDesc('id')
            ->limit(self::TAG_SAMPLE_EVENTS);

        $counts = [];

        DB::table('event_tags')
            ->select('key', 'value', DB::raw('count(*) as aggregate'))
            ->where('issue_id', $issue->id)
            ->whereIn('event_id', $sample()->select('id'))
            ->groupBy('key', 'value')
            ->get()
            ->each(function (object $row) use (&$counts): void {
                $counts[(string) $row->key][(string) $row->value] = (int) $row->aggregate;
            });

        foreach (['environment', 'release'] as $column) {
            if (isset($counts[$column])) {
                continue;
            }

            DB::query()
                ->fromSub($sample()->select($column), 'sample')
                ->select($column, DB::raw('count(*) as aggregate'))
                ->whereNotNull($column)
                ->groupBy($column)
                ->get()
                ->each(function (object $row) use (&$counts, $column): void {
                    $counts[$column][(string) $row->{$column}] = (int) $row->aggregate;
                });
        }

        ksort($counts);
        $tags = [];

        foreach ($counts as $key => $values) {
            arsort($values);
            $total = array_sum($values);
            $top = [];

            foreach (array_slice($values, 0, self::TOP_TAG_VALUES, true) as $value => $count) {
                $top[] = ['value' => (string) $value, 'count' => $count, 'share' => round($count / $total, 4)];
            }

            $tags[] = ['key' => (string) $key, 'total' => $total, 'values' => $top];
        }

        return $tags;
    }

    /**
     * A JSON object as an array, or null. A list or a scalar is not an
     * object.
     *
     * @return array<string, mixed>|null
     */
    private static function object(mixed $value): ?array
    {
        return is_array($value) && ($value === [] || ! array_is_list($value)) ? $value : null;
    }
}
