<?php

namespace App\Http\Controllers;

use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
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

        $logsQuery = DB::table('check_logs')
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
            ->limit(5000);

        if (is_string($after) && $after !== '') {
            $logsQuery->where('check_logs.checked_at', '>', $after);
        }

        return response()->json([
            'websites' => $websites,
            'logs' => $logsQuery->get(),
        ]);
    }
}
