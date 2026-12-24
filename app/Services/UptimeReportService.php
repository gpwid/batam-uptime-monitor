<?php

namespace App\Services;

use App\Models\CheckLog;
use App\Models\Website;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class UptimeReportService
{
    public const CHECK_INTERVAL_MINUTES = 5;

    public function buildOverview(string $period = '24h', ?string $month = null): array
    {
        $window = $this->resolveWindow($period, $month);

        $websites = Website::query()
            ->where('is_active', true)
            ->with('latestLog')
            ->orderByDesc('weight')
            ->orderBy('name')
            ->get();

        $websiteIds = $websites->pluck('id')->all();

        $groupedBuckets = $this->queryBuckets($websiteIds, $window);

        $siteReports = [];
        $sumUptime = 0.0;
        $sitesWithData = 0;
        $weightedUptimeSum = 0.0;
        $totalWeightWithData = 0;

        $globalMsSum = 0;
        $globalMsCount = 0;
        $globalDownChecks = 0;

        $upNow = 0;
        $downNow = 0;
        $uncheckedNow = 0;
        $lastCheckedAt = null;

        foreach ($websites as $website) {
            $latest = $website->latestLog;

            if (!$latest) {
                $uncheckedNow++;
            } elseif ($latest->is_up) {
                $upNow++;
            } else {
                $downNow++;
            }

            if ($latest && (!$lastCheckedAt || $latest->checked_at->gt($lastCheckedAt))) {
                $lastCheckedAt = $latest->checked_at;
            }

            $siteBucketMap = $groupedBuckets[$website->id] ?? [];
            $bars = [];
            $siteTotal = 0;
            $siteUp = 0;
            $siteMsSum = 0;
            $siteMsCount = 0;

            foreach ($window['slots'] as $slot) {
                $row = $siteBucketMap[$slot['key']] ?? null;
                $total = (int) ($row['total'] ?? 0);
                $up = (int) ($row['up'] ?? 0);
                $down = $total - $up;

                $siteTotal += $total;
                $siteUp += $up;
                $siteMsSum += (int) ($row['sum_ms'] ?? 0);
                $siteMsCount += (int) ($row['ms_count'] ?? 0);

                $uptime = $total > 0 ? round(($up / $total) * 100, 2) : null;

                $status = match (true) {
                    $total === 0 => 'empty',
                    $down === 0 => 'up',
                    $uptime >= 90.0 => 'degraded',
                    default => 'down',
                };

                $bars[] = [
                    'label' => $slot['label'],
                    'status' => $status,
                    'uptime' => $uptime,
                    'up' => $up,
                    'total' => $total,
                    'down' => $down,
                    'downtime_minutes' => $down * self::CHECK_INTERVAL_MINUTES,
                ];
            }

            $siteDown = $siteTotal - $siteUp;
            $siteUptime = $siteTotal > 0 ? round(($siteUp / $siteTotal) * 100, 2) : null;
            $siteAvgMs = $siteMsCount > 0 ? (int) round($siteMsSum / $siteMsCount) : null;

            if ($siteUptime !== null) {
                $sumUptime += $siteUptime;
                $sitesWithData++;
                $weightedUptimeSum += ($siteUptime * $website->weight);
                $totalWeightWithData += $website->weight;
            }

            $globalMsSum += $siteMsSum;
            $globalMsCount += $siteMsCount;
            $globalDownChecks += $siteDown;

            $siteReports[] = [
                'id' => $website->id,
                'name' => $website->name,
                'url' => $website->url,
                'host' => parse_url($website->url, PHP_URL_HOST) ?: $website->url,
                'weight' => $website->weight,
                'keyword' => $website->keyword,
                'current_status' => !$latest ? 'unknown' : ($latest->is_up ? 'up' : 'down'),
                'latest_http_code' => $latest?->http_code,
                'latest_ms' => $latest?->response_time_ms,
                'latest_error' => $latest?->error_message,
                'latest_checked_at' => $latest?->checked_at,
                'uptime' => $siteUptime,
                'avg_ms' => $siteAvgMs,
                'total_checks' => $siteTotal,
                'down_checks' => $siteDown,
                'downtime_minutes' => $siteDown * self::CHECK_INTERVAL_MINUTES,
                'bars' => $bars,
            ];
        }

        $totalActive = $websites->count();

        $globalStatus = match (true) {
            $totalActive === 0 || ($upNow + $downNow) === 0 => 'unknown',
            $downNow === 0 => 'operational',
            $downNow < $totalActive => 'partial',
            default => 'major',
        };

        $recentIncidents = CheckLog::query()
            ->with('website:id,name,url')
            ->where('is_up', false)
            ->whereBetween('checked_at', [
                $window['start']->toDateTimeString(),
                $window['end']->toDateTimeString(),
            ])
            ->orderByDesc('checked_at')
            ->limit(15)
            ->get();

        $availableMonths = DB::table('check_logs')
            ->selectRaw("DISTINCT strftime('%Y-%m', checked_at) as ym")
            ->orderByDesc('ym')
            ->pluck('ym')
            ->filter()
            ->values()
            ->all();

        return [
            'period' => $window['period'],
            'month' => $window['month'],
            'period_label' => $window['label'],
            'start_label' => $window['start_label'],
            'end_label' => $window['end_label'],
            'available_months' => $availableMonths,
            'summary' => [
                'global_status' => $globalStatus,
                'total_sites' => $totalActive,
                'up_now' => $upNow,
                'down_now' => $downNow,
                'unchecked_now' => $uncheckedNow,
                'last_checked_at' => $lastCheckedAt,
                'avg_uptime' => $sitesWithData > 0 ? round($sumUptime / $sitesWithData, 2) : null,
                'weighted_uptime' => $totalWeightWithData > 0 ? round($weightedUptimeSum / $totalWeightWithData, 2) : null,
                'total_weight' => $totalWeightWithData,
                'avg_ms' => $globalMsCount > 0 ? (int) round($globalMsSum / $globalMsCount) : null,
                'down_checks' => $globalDownChecks,
                'downtime_minutes' => $globalDownChecks * self::CHECK_INTERVAL_MINUTES,
            ],
            'sites' => $siteReports,
            'incidents' => $recentIncidents,
        ];
    }

    private function resolveWindow(string $period, ?string $month): array
    {
        $now = now();

        if ($month && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $slots = [];

            for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
                $slots[] = [
                    'key' => $cursor->format('Y-m-d'),
                    'label' => $cursor->format('d M Y'),
                ];
            }

            return [
                'period' => 'month',
                'month' => $month,
                'bucket_mode' => 'daily',
                'start' => $start,
                'end' => $end,
                'label' => $start->format('F Y'),
                'start_label' => $start->format('d M'),
                'end_label' => $end->format('d M'),
                'slots' => $slots,
            ];
        }

        $period = in_array($period, ['2h', '24h', '7d', '30d', '90d', '1y'], true) ? $period : '24h';

        if ($period === '2h') {
            $blockMinute = intdiv($now->minute, 5) * 5;
            $endSlot = $now->copy()->setTime($now->hour, $blockMinute, 0);
            $start = $endSlot->copy()->subMinutes(23 * 5);
            $end = $endSlot->copy()->addMinutes(5)->subSecond();
            $slots = [];

            for ($i = 0; $i < 24; $i++) {
                $cursor = $start->copy()->addMinutes($i * 5);
                $slots[] = [
                    'key' => $cursor->format('Y-m-d H:i'),
                    'label' => $cursor->format('d M, H:i') . ' WIB',
                ];
            }

            return [
                'period' => '2h',
                'month' => null,
                'bucket_mode' => 'five_minutely',
                'start' => $start,
                'end' => $end,
                'label' => '2 Jam Terakhir (Per 5 Menit)',
                'start_label' => '2 jam lalu',
                'end_label' => 'Sekarang',
                'slots' => $slots,
            ];
        }

        if ($period === '24h') {
            $start = $now->copy()->subHours(23)->startOfHour();
            $end = $now->copy()->endOfHour();
            $slots = [];

            for ($i = 0; $i < 24; $i++) {
                $cursor = $start->copy()->addHours($i);
                $slots[] = [
                    'key' => $cursor->format('Y-m-d H'),
                    'label' => $cursor->format('d M, H:00') . ' WIB',
                ];
            }

            return [
                'period' => '24h',
                'month' => null,
                'bucket_mode' => 'hourly',
                'start' => $start,
                'end' => $end,
                'label' => '24 Jam Terakhir',
                'start_label' => '24 jam lalu',
                'end_label' => 'Sekarang',
                'slots' => $slots,
            ];
        }

        if ($period === '7d') {
            $blockHour = intdiv($now->hour, 6) * 6;
            $endSlot = $now->copy()->setTime($blockHour, 0, 0);
            $start = $endSlot->copy()->subHours(27 * 6);
            $end = $endSlot->copy()->addHours(6)->subSecond();
            $slots = [];

            for ($i = 0; $i < 28; $i++) {
                $cursor = $start->copy()->addHours($i * 6);
                $slots[] = [
                    'key' => $cursor->format('Y-m-d H'),
                    'label' => $cursor->format('d M, H:00') . '–' . $cursor->copy()->addHours(6)->format('H:00'),
                ];
            }

            return [
                'period' => '7d',
                'month' => null,
                'bucket_mode' => 'six_hourly',
                'start' => $start,
                'end' => $end,
                'label' => '7 Hari Terakhir',
                'start_label' => '7 hari lalu',
                'end_label' => 'Hari ini',
                'slots' => $slots,
            ];
        }

        if ($period === '1y') {
            $start = $now->copy()->startOfMonth()->subMonths(11);
            $end = $now->copy()->endOfMonth();
            $slots = [];

            for ($i = 0; $i < 12; $i++) {
                $cursor = $start->copy()->addMonths($i);
                $slots[] = [
                    'key' => $cursor->format('Y-m'),
                    'label' => $cursor->format('M Y'),
                ];
            }

            return [
                'period' => '1y',
                'month' => null,
                'bucket_mode' => 'monthly',
                'start' => $start,
                'end' => $end,
                'label' => '12 Bulan Terakhir',
                'start_label' => $start->format('M Y'),
                'end_label' => $end->format('M Y'),
                'slots' => $slots,
            ];
        }

        $normalizedPeriod = $period === '90d' ? '90d' : '30d';
        $days = $normalizedPeriod === '90d' ? 90 : 30;
        $start = $now->copy()->subDays($days - 1)->startOfDay();
        $end = $now->copy()->endOfDay();
        $slots = [];

        for ($i = 0; $i < $days; $i++) {
            $cursor = $start->copy()->addDays($i);
            $slots[] = [
                'key' => $cursor->format('Y-m-d'),
                'label' => $cursor->format('d M Y'),
            ];
        }

        return [
            'period' => $normalizedPeriod,
            'month' => null,
            'bucket_mode' => 'daily',
            'start' => $start,
            'end' => $end,
            'label' => "{$days} Hari Terakhir",
            'start_label' => "{$days} hari lalu",
            'end_label' => 'Hari ini',
            'slots' => $slots,
        ];
    }


    private function queryBuckets(array $websiteIds, array $window): array
    {
        if (empty($websiteIds)) {
            return [];
        }

        $sqlFormat = match ($window['bucket_mode']) {
            'five_minutely' => '%Y-%m-%d %H:%M',
            'hourly', 'six_hourly' => '%Y-%m-%d %H',
            'monthly' => '%Y-%m',
            default => '%Y-%m-%d',
        };


        $rows = DB::table('check_logs')
            ->selectRaw("
                website_id,
                strftime('{$sqlFormat}', checked_at) as bucket,
                COUNT(*) as total,
                SUM(CASE WHEN is_up = 1 THEN 1 ELSE 0 END) as up_count,
                SUM(COALESCE(response_time_ms, 0)) as sum_ms,
                COUNT(response_time_ms) as ms_count
            ")
            ->whereIn('website_id', $websiteIds)
            ->whereBetween('checked_at', [
                $window['start']->toDateTimeString(),
                $window['end']->toDateTimeString(),
            ])
            ->groupBy('website_id', 'bucket')
            ->get();

        $grouped = [];

        foreach ($rows as $row) {
            $key = $row->bucket;

            if ($window['bucket_mode'] === 'six_hourly') {
                [$date, $hour] = explode(' ', $row->bucket);
                $block = intdiv((int) $hour, 6) * 6;
                $key = sprintf('%s %02d', $date, $block);
            } elseif ($window['bucket_mode'] === 'five_minutely') {
                [$date, $time] = explode(' ', $row->bucket);
                [$hour, $minute] = explode(':', $time);
                $block = intdiv((int) $minute, 5) * 5;
                $key = sprintf('%s %s:%02d', $date, $hour, $block);
            }


            if (!isset($grouped[$row->website_id][$key])) {
                $grouped[$row->website_id][$key] = [
                    'total' => 0,
                    'up' => 0,
                    'sum_ms' => 0,
                    'ms_count' => 0,
                ];
            }

            $grouped[$row->website_id][$key]['total'] += (int) $row->total;
            $grouped[$row->website_id][$key]['up'] += (int) $row->up_count;
            $grouped[$row->website_id][$key]['sum_ms'] += (int) $row->sum_ms;
            $grouped[$row->website_id][$key]['ms_count'] += (int) $row->ms_count;
        }

        return $grouped;
    }
}
