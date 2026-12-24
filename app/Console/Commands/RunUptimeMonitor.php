<?php

namespace App\Console\Commands;

use App\Models\CheckLog;
use App\Models\Website;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RunUptimeMonitor extends Command
{
    protected $signature = 'monitor:run';
    protected $description = 'Menjalankan pengecekan uptime paralel dengan konfirmasi ulang (re-check)';

    private const CHUNK_SIZE = 10;
    private const RETRY_DELAY_SECONDS = 3;

    public function handle(): int
    {
        $websites = Website::where('is_active', true)->get();

        if ($websites->isEmpty()) {
            $this->warn('Belum ada website aktif. Jalankan php artisan monitor:import terlebih dahulu.');
            return self::SUCCESS;
        }

        $checkedAt = now()->toDateTimeString();
        $finalResults = [];
        $failedWebsites = collect();

        // Tahap 1: Pengecekan awal paralel
        foreach ($websites->chunk(self::CHUNK_SIZE) as $chunk) {
            $responses = $this->fetchPool($chunk, connectTimeout: 5, timeout: 10);

            foreach ($chunk as $website) {
                $result = $this->evaluateResponse($website, $responses[(string) $website->id] ?? null);

                if ($result['is_up']) {
                    $finalResults[$website->id] = $result;
                } else {
                    $failedWebsites->push($website);
                }
            }
        }

        // Tahap 2: Konfirmasi ulang (re-check) khusus situs yang gagal di Tahap 1
        $recoveredCount = 0;

        if ($failedWebsites->isNotEmpty()) {
            $this->line(
                "<fg=yellow>[RETRY]</> {$failedWebsites->count()} situs gagal di tahap awal, mengecek ulang dalam "
                . self::RETRY_DELAY_SECONDS . ' detik...'
            );
            sleep(self::RETRY_DELAY_SECONDS);

            foreach ($failedWebsites->chunk(self::CHUNK_SIZE) as $chunk) {
                $responses = $this->fetchPool($chunk, connectTimeout: 8, timeout: 12);

                foreach ($chunk as $website) {
                    $result = $this->evaluateResponse($website, $responses[(string) $website->id] ?? null);
                    $result['recovered'] = $result['is_up'];

                    if ($result['is_up']) {
                        $recoveredCount++;
                    }

                    $finalResults[$website->id] = $result;
                }
            }
        }

        // Susun log & simpan massal ke SQLite
        $batchLogs = [];
        $upCount = 0;
        $downCount = 0;

        foreach ($websites as $website) {
            $result = $finalResults[$website->id];

            $batchLogs[] = [
                'website_id' => $website->id,
                'is_up' => $result['is_up'],
                'http_code' => $result['http_code'],
                'response_time_ms' => $result['response_time_ms'],
                'error_message' => $result['error_message'],
                'checked_at' => $checkedAt,
            ];

            if ($result['is_up']) {
                $upCount++;
                $tag = $result['recovered'] ? '<fg=yellow>[UP*]</> ' : '<fg=green>[UP]</>  ';
                $this->line("{$tag} {$website->name} ({$result['http_code']}, {$result['response_time_ms']} ms)");
            } else {
                $downCount++;
                $this->line("<fg=red>[DOWN]</> {$website->name} — {$result['error_message']}");
            }
        }

        foreach (array_chunk($batchLogs, 50) as $logChunk) {
            CheckLog::insert($logChunk);
        }

        $this->newLine();
        $retryNote = $recoveredCount > 0 ? " | Pulih saat retry: {$recoveredCount}" : '';
        $this->info("Pengecekan selesai ({$checkedAt}) | UP: {$upCount}, DOWN: {$downCount}{$retryNote}");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Website>  $chunk
     * @return array<string, mixed>
     */
    private function fetchPool(Collection $chunk, int $connectTimeout, int $timeout): array
    {
        return Http::pool(function (Pool $pool) use ($chunk, $connectTimeout, $timeout) {
            foreach ($chunk as $website) {
                $pool->as((string) $website->id)
                    ->withHeaders(['User-Agent' => 'DiskominfoBatam-UptimeMonitor/1.0'])
                    ->withOptions([
                        'verify' => $website->verify_ssl,
                        'allow_redirects' => true,
                    ])
                    ->connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->get($website->url);
            }
        });
    }

    private function evaluateResponse(Website $website, mixed $response): array
    {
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
                        $errorMessage = Str::limit("Keyword tidak ditemukan: {$website->keyword}", 250);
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

        return [
            'is_up' => $isUp,
            'http_code' => $httpCode,
            'response_time_ms' => $responseTimeMs,
            'error_message' => $errorMessage,
            'recovered' => false,
        ];
    }
}
