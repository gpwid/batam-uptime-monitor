<?php

namespace App\Console\Commands;

use App\Models\CheckLog;
use App\Models\Website;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RunUptimeMonitor extends Command
{
    protected $signature = 'monitor:run';
    protected $description = 'Menjalankan pengecekan uptime paralel untuk semua website aktif';

    public function handle(): int
    {
        $websites = Website::where('is_active', true)->get();

        if ($websites->isEmpty()) {
            $this->warn('Belum ada website aktif. Jalankan php artisan monitor:import terlebih dahulu.');
            return self::SUCCESS;
        }

        $checkedAt = now()->toDateTimeString();
        $upCount = 0;
        $downCount = 0;

        foreach ($websites->chunk(10) as $chunk) {
            $responses = Http::pool(function (Pool $pool) use ($chunk) {
                foreach ($chunk as $website) {
                    $pool->as((string) $website->id)
                        ->withHeaders(['User-Agent' => 'DiskominfoBatam-UptimeMonitor/1.0'])
                        ->withOptions([
                            'verify' => $website->verify_ssl,
                            'allow_redirects' => true,
                            'force_ip_resolve' => 'v4'
                        ])
                        ->connectTimeout(5)
                        ->timeout(10)
                        ->get($website->url);
                }
            });

            $batchLogs = [];

            foreach ($chunk as $website) {
                $response = $responses[(string) $website->id];
                $isUp = false;
                $httpCode = null;
                $responseTimeMs = null;
                $errorMessage = null;

                if ($response instanceof Response) {
                    $httpCode = $response->status();
                    $totalTime = $response->transferStats?->getHandlerStat('total_time');
                    $responseTimeMs = is_numeric($totalTime) ? (int) round($totalTime * 1000) : null;

                    if ($response->successful()) {
                        if (filled($website->keyword)) {
                            $matched = str_contains(
                                mb_strtolower($response->body()),
                                mb_strtolower($website->keyword)
                            );

                            if ($matched) {
                                $isUp = true;
                            } else {
                                $errorMessage = "Keyword tidak ditemukan: {$website->keyword}";
                            }
                        } else {
                            $isUp = true;
                        }
                    } else {
                        $errorMessage = "HTTP Error {$httpCode}";
                    }
                } elseif ($response instanceof \Throwable) {
                    $errorMessage = Str::limit($response->getMessage(), 200);
                } else {
                    $errorMessage = 'Respon tidak dikenali';
                }

                $batchLogs[] = [
                    'website_id' => $website->id,
                    'is_up' => $isUp,
                    'http_code' => $httpCode,
                    'response_time_ms' => $responseTimeMs,
                    'error_message' => $errorMessage,
                    'checked_at' => $checkedAt,
                ];

                if ($isUp) {
                    $upCount++;
                    $this->line("<fg=green>[UP]</>   {$website->name} ({$httpCode}, {$responseTimeMs} ms)");
                } else {
                    $downCount++;
                    $this->line("<fg=red>[DOWN]</> {$website->name} — {$errorMessage}");
                }
            }

            CheckLog::insert($batchLogs);
        }

        $this->newLine();
        $this->info("Pengecekan selesai ({$checkedAt}) | UP: {$upCount}, DOWN: {$downCount}");

        return self::SUCCESS;
    }
}
