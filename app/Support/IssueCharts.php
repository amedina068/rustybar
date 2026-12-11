<?php

namespace App\Support;

use App\Models\IssueHourlyCount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The event counts of issues for the charts. They read issue_hourly_counts,
 * so they stay correct after the retention job removes old events.
 *
 * The buckets are in UTC. The last bucket is the current hour or day.
 */
final class IssueCharts
{
    /**
     * The counts of the last 24 hours for each issue, oldest hour first.
     *
     * @param  list<int>  $issueIds
     * @return array<int, list<int>>
     */
    public static function sparklines(array $issueIds): array
    {
        $end = CarbonImmutable::now('UTC')->startOfHour();
        $start = $end->subHours(23);
        $result = array_fill_keys($issueIds, array_fill(0, 24, 0));

        if ($issueIds === []) {
            return $result;
        }

        DB::table('issue_hourly_counts')
            ->whereIn('issue_id', $issueIds)
            ->where('hour', '>=', $start->format('Y-m-d H:i:s'))
            ->get(['issue_id', 'hour', 'count'])
            ->each(function (object $row) use (&$result, $start): void {
                $index = (int) $start->diffInHours(CarbonImmutable::parse((string) $row->hour, 'UTC'));

                if ($index >= 0 && $index < 24) {
                    $result[(int) $row->issue_id][$index] += (int) $row->count;
                }
            });

        return $result;
    }

    /**
     * The chart of one issue: 24 hourly buckets and 14 daily buckets.
     *
     * @return array{hours: list<array{time: string, count: int}>, days: list<array{time: string, count: int}>}
     */
    public static function forIssue(int $issueId): array
    {
        $now = CarbonImmutable::now('UTC');
        $hourStart = $now->startOfHour()->subHours(23);
        $dayStart = $now->startOfDay()->subDays(13);

        $hours = [];
        $days = [];

        for ($i = 0; $i < 24; $i++) {
            $hours[$hourStart->addHours($i)->format('Y-m-d H:00')] = 0;
        }

        for ($i = 0; $i < 14; $i++) {
            $days[$dayStart->addDays($i)->format('Y-m-d')] = 0;
        }

        IssueHourlyCount::query()
            ->where('issue_id', $issueId)
            ->where('hour', '>=', $dayStart->format('Y-m-d H:i:s'))
            ->toBase()
            ->get(['hour', 'count'])
            ->each(function (object $row) use (&$hours, &$days): void {
                $hour = CarbonImmutable::parse((string) $row->hour, 'UTC');
                $hourKey = $hour->format('Y-m-d H:00');
                $dayKey = $hour->format('Y-m-d');

                if (array_key_exists($hourKey, $hours)) {
                    $hours[$hourKey] += (int) $row->count;
                }

                if (array_key_exists($dayKey, $days)) {
                    $days[$dayKey] += (int) $row->count;
                }
            });

        return [
            'hours' => self::points($hours, 'Y-m-d H:00', 'Y-m-d\TH:00:00\Z'),
            'days' => self::points($days, 'Y-m-d', 'Y-m-d'),
        ];
    }

    /**
     * @param  array<string, int>  $buckets
     * @return list<array{time: string, count: int}>
     */
    private static function points(array $buckets, string $from, string $to): array
    {
        $points = [];

        foreach ($buckets as $key => $count) {
            $points[] = ['time' => CarbonImmutable::createFromFormat($from, $key, 'UTC')->format($to), 'count' => $count];
        }

        return $points;
    }
}
