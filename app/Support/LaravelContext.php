<?php

namespace App\Support;

/**
 * The Laravel facts of an event: the HTTP route, the queue job or the
 * Artisan command. sentry-laravel sends them in several places (the
 * transaction, the trace context, the breadcrumbs and the tags). This class
 * collects them in one shape for the issue page, the API and the MCP tools.
 *
 * It returns null when the event does not come from a Laravel app.
 */
final class LaravelContext
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{kind: string|null, route: array<string, mixed>|null, queue_job: array<string, mixed>|null, command: array<string, mixed>|null, versions: array<string, string|null>}|null
     */
    public static function from(array $payload): ?array
    {
        if (! self::isLaravel($payload)) {
            return null;
        }

        $trace = is_array($payload['contexts']['trace'] ?? null) ? $payload['contexts']['trace'] : [];
        $op = is_string($trace['op'] ?? null) ? $trace['op'] : '';
        $traceData = is_array($trace['data'] ?? null) ? $trace['data'] : [];
        $tags = is_array($payload['tags'] ?? null) ? $payload['tags'] : [];
        $jobCrumb = self::lastBreadcrumb($payload, fn (string $category): bool => $category === 'queue.job');
        $commandCrumb = self::lastBreadcrumb($payload, fn (string $category): bool => $category === 'artisan.command' || $category === 'console.command');

        $queueJob = null;

        if ($op === 'queue.process' || $jobCrumb !== null) {
            $data = is_array($jobCrumb['data'] ?? null) ? $jobCrumb['data'] : [];
            $retries = $traceData['messaging.message.retry.count'] ?? null;

            $queueJob = array_filter([
                'job' => $data['resolved'] ?? $data['job'] ?? $payload['transaction'] ?? null,
                'queue' => $data['queue'] ?? $traceData['messaging.destination.name'] ?? null,
                'connection' => $data['connection'] ?? $traceData['messaging.destination.connection'] ?? null,
                'attempts' => $data['attempts'] ?? (is_int($retries) ? $retries + 1 : null),
                'message_id' => $traceData['messaging.message.id'] ?? null,
            ], fn (mixed $value): bool => $value !== null);
        }

        $command = null;

        // rollbar-php sends the command line in the server context.
        $argv = $payload['contexts']['server']['argv'] ?? null;
        $artisan = is_array($argv) && isset($argv[0], $argv[1]) && is_string($argv[1]) && basename((string) $argv[0]) === 'artisan';

        if ($artisan && $commandCrumb === null && ! isset($tags['command'])) {
            $tags['command'] = $argv[1];
        }

        if (str_starts_with($op, 'console') || $commandCrumb !== null || isset($tags['command'])) {
            $data = is_array($commandCrumb['data'] ?? null) ? $commandCrumb['data'] : [];
            $name = $tags['command'] ?? null;

            if ($name === null && is_string($commandCrumb['message'] ?? null)) {
                $name = trim((string) preg_replace('/^.*Artisan command:\s*/i', '', $commandCrumb['message'])) ?: null;
            }

            $command = array_filter([
                'name' => $name ?? $payload['transaction'] ?? null,
                'input' => $data['input'] ?? ($artisan ? implode(' ', array_map('strval', array_slice($argv, 1))) : null),
                'exit_code' => $data['exit'] ?? $data['exit_code'] ?? null,
                'scheduled' => str_contains($op, 'schedule') ? true : null,
            ], fn (mixed $value): bool => $value !== null);
        }

        $route = null;
        $request = is_array($payload['request'] ?? null) ? $payload['request'] : null;

        if ($queueJob === null && $command === null && ($request !== null || $op === 'http.server')) {
            $route = array_filter([
                'method' => $request['method'] ?? $traceData['http.request.method'] ?? null,
                'uri' => $traceData['http.route'] ?? $payload['transaction'] ?? null,
                'name' => $tags['route.name'] ?? $traceData['route.name'] ?? null,
                'action' => $traceData['code.function'] ?? $tags['route.action'] ?? null,
                'url' => $request['url'] ?? null,
            ], fn (mixed $value): bool => $value !== null);
        }

        return [
            'kind' => match (true) {
                $queueJob !== null => 'queue_job',
                $command !== null => 'command',
                $route !== null => 'route',
                default => null,
            },
            'route' => $route ?: null,
            'queue_job' => $queueJob ?: null,
            'command' => $command ?: null,
            'versions' => [
                'laravel' => self::string($payload['modules']['laravel/framework'] ?? null),
                'php' => ($payload['contexts']['runtime']['name'] ?? null) === 'php' ? self::string($payload['contexts']['runtime']['version'] ?? null) : null,
                'sdk' => self::string(trim(($payload['sdk']['name'] ?? '').' '.($payload['sdk']['version'] ?? ''))) ?: null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function isLaravel(array $payload): bool
    {
        $sdk = is_string($payload['sdk']['name'] ?? null) ? $payload['sdk']['name'] : '';
        $framework = is_string($payload['contexts']['rollbar']['framework'] ?? null) ? $payload['contexts']['rollbar']['framework'] : '';

        return str_contains(strtolower($sdk), 'laravel')
            || isset($payload['modules']['laravel/framework'])
            || str_contains(strtolower($framework), 'laravel');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(string): bool  $matches
     * @return array<string, mixed>|null
     */
    private static function lastBreadcrumb(array $payload, callable $matches): ?array
    {
        $breadcrumbs = is_array($payload['breadcrumbs'] ?? null) ? $payload['breadcrumbs'] : [];

        foreach (array_reverse($breadcrumbs) as $breadcrumb) {
            if (is_array($breadcrumb) && is_string($breadcrumb['category'] ?? null) && $matches($breadcrumb['category'])) {
                return $breadcrumb;
            }
        }

        return null;
    }

    private static function string(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
