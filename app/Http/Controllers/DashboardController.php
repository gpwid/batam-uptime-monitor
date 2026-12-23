<?php

namespace App\Http\Controllers;

use App\Services\RemoteSyncService;
use App\Services\UptimeReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        RemoteSyncService $syncService,
        UptimeReportService $reportService
    ): View {
        $syncService->syncIfNeeded(force: $request->boolean('sync'));

        $period = (string) $request->query('period', '24h');
        $month = $request->query('month');

        $report = $reportService->buildOverview(
            period: $period,
            month: is_string($month) && $month !== '' ? $month : null
        );

        return view('dashboard.index', [
            'report' => $report,
        ]);
    }
}
