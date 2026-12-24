<?php

namespace Tests\Feature;

use App\Models\CheckLog;
use App\Models\Website;
use App\Services\UptimeReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoreFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sqlite_pragmas_are_applied_without_silent_failure(): void
    {
        $sync = DB::selectOne('PRAGMA synchronous');
        $timeout = DB::selectOne('PRAGMA busy_timeout');

        // NORMAL mode in SQLite is represented as integer 1.
        $this->assertSame(1, (int) $sync->synchronous);
        $this->assertSame(5000, (int) $timeout->timeout);
    }

    public function test_sync_export_keeps_boundary_timestamp_cycle_intact(): void
    {
        config(['services.monitor_sync.token' => 'secret-token']);

        $website = Website::create([
            'name' => 'Portal Batam',
            'url' => 'https://batam.go.id',
        ]);

        $batch = [];
        for ($i = 0; $i < 4998; $i++) {
            $batch[] = [
                'website_id' => $website->id,
                'is_up' => true,
                'http_code' => 200,
                'response_time_ms' => 100,
                'error_message' => null,
                'checked_at' => '2026-12-24 10:00:00',
            ];
        }
        for ($i = 0; $i < 5; $i++) {
            $batch[] = [
                'website_id' => $website->id,
                'is_up' => true,
                'http_code' => 200,
                'response_time_ms' => 120,
                'error_message' => null,
                'checked_at' => '2026-12-24 10:05:00',
            ];
        }

        foreach (array_chunk($batch, 500) as $chunk) {
            CheckLog::insert($chunk);
        }

        $first = $this->getJson('/sync/export', ['X-Sync-Token' => 'secret-token']);
        $first->assertOk();
        $firstLogs = $first->json('logs');
        $this->assertCount(4998, $firstLogs);

        $second = $this->getJson('/sync/export?after=2026-12-24%2010:00:00', ['X-Sync-Token' => 'secret-token']);
        $second->assertOk();
        $this->assertCount(5, $second->json('logs'));
    }

    public function test_import_command_aborts_when_json_has_no_valid_websites(): void
    {
        Website::create([
            'name' => 'Diskominfo',
            'url' => 'https://diskominfo.batam.go.id',
            'is_active' => true,
        ]);

        $tmpFile = tempnam(sys_get_temp_dir(), 'websites_');
        file_put_contents($tmpFile, json_encode([['name' => '', 'url' => '']]));

        try {
            $this->artisan('monitor:import', ['file' => $tmpFile])->assertFailed();
            $this->assertTrue(Website::where('url', 'https://diskominfo.batam.go.id')->value('is_active'));
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_report_service_ignores_invalid_month_and_dashboard_keeps_dark_left_border(): void
    {
        $website = Website::create([
            'name' => 'Layanan Utama',
            'url' => 'https://layanan.batam.go.id',
        ]);

        CheckLog::create([
            'website_id' => $website->id,
            'is_up' => true,
            'http_code' => 200,
            'response_time_ms' => 85,
            'checked_at' => now(),
        ]);

        $report = app(UptimeReportService::class)->buildOverview('24h', '2026-99');
        $this->assertSame('24h', $report['period']);
        $this->assertNull($report['month']);

        $this->get('/')
            ->assertOk()
            ->assertSee('dark:border-l-emerald-500', false);
    }
}
