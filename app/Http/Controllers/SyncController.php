<?php

namespace App\Http\Controllers;

use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    private const MAX_LOGS = 5000;

    public function export(Request $request): JsonResponse
    {
        $expectedToken = (string) config('services.monitor_sync.token');
        $providedToken = (string) $request->header('X-Sync-Token');

        if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            abort(403, 'Token sinkronisasi tidak valid.');
        }

        $after = $request->query('after');

        $websites = Website::query()
            ->select(['name', 'url', 'keyword', 'weight', 'verify_ssl', 'is_active'])
            ->get();

        $baseQuery = DB::table('check_logs')
            ->join('websites', 'websites.id', '=', 'check_logs.website_id')
            ->select([
                'websites.url as website_url',
                'check_logs.is_up',
                'check_logs.http_code',
                'check_logs.response_time_ms',
                'check_logs.error_message',
                'check_logs.checked_at',
            ])
            ->orderBy('check_logs.checked_at')
            ->orderBy('check_logs.id');

        if (is_string($after) && $after !== '') {
            $baseQuery->where('check_logs.checked_at', '>', $after);
        }

        $logs = (clone $baseQuery)->limit(self::MAX_LOGS)->get();

        // Keep each timestamp cycle whole so the next `checked_at > after` sync cannot skip rows.
        if ($logs->count() === self::MAX_LOGS) {
            $boundary = $logs->last()->checked_at;

            if ($logs->first()->checked_at === $boundary) {
                $logs = (clone $baseQuery)
                    ->where('check_logs.checked_at', '=', $boundary)
                    ->get();
            } else {
                $logs = $logs
                    ->filter(fn (object $row) => $row->checked_at !== $boundary)
                    ->values();
            }
        }

        return response()->json([
            'websites' => $websites,
            'logs' => $logs,
        ]);
    }
}
