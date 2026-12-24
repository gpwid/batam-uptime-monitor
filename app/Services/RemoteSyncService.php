<?php

namespace App\Services;

use App\Models\CheckLog;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RemoteSyncService
{
    public function syncIfNeeded(bool $force = false): void
    {
        $remoteUrl = rtrim((string) config('services.monitor_sync.remote_url'), '/');
        $token = (string) config('services.monitor_sync.token');

        if ($remoteUrl === '' || $token === '') {
            return;
        }

        if (!$force && Cache::has('monitor_remote_synced')) {
            return;
        }

        try {
            $lastCheckedAt = CheckLog::max('checked_at');

            $response = Http::timeout(8)
                ->withHeaders(['X-Sync-Token' => $token])
                ->get("{$remoteUrl}/sync/export", [
                    'after' => $lastCheckedAt,
                ]);

            if (!$response->successful()) {
                Cache::put('monitor_remote_synced', false, now()->addSeconds(15));
                return;
            }

            $payload = $response->json();

            if (!is_array($payload)) {
                Cache::put('monitor_remote_synced', false, now()->addSeconds(15));
                return;
            }

            $urlToId = [];

            foreach ($payload['websites'] ?? [] as $item) {
                $website = Website::updateOrCreate(
                    ['url' => $item['url']],
                    [
                        'name' => $item['name'],
                        'keyword' => $item['keyword'],
                        'weight' => (int) $item['weight'],
                        'verify_ssl' => (bool) $item['verify_ssl'],
                        'is_active' => (bool) $item['is_active'],
                    ]
                );

                $urlToId[$website->url] = $website->id;
            }

            $batch = [];

            foreach ($payload['logs'] ?? [] as $log) {
                $websiteId = $urlToId[$log['website_url']] ?? null;

                if (!$websiteId) {
                    continue;
                }

                $batch[] = [
                    'website_id' => $websiteId,
                    'is_up' => (bool) $log['is_up'],
                    'http_code' => $log['http_code'],
                    'response_time_ms' => $log['response_time_ms'],
                    'error_message' => $log['error_message'],
                    'checked_at' => $log['checked_at'],
                ];
            }

            foreach (array_chunk($batch, 100) as $chunk) {
                CheckLog::insert($chunk);
            }

            Cache::put('monitor_remote_synced', true, now()->addSeconds(60));
        } catch (\Throwable $e) {
            Cache::put('monitor_remote_synced', false, now()->addSeconds(15));
            report($e);
        }
    }
}
