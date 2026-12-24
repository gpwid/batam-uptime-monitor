@extends('layouts.app')

@section('title', 'Status Layanan · Batam Uptime Monitor')

@section('content')
    @php
        $summary = $report['summary'];
        $statusMeta = match ($summary['global_status']) {
            'operational' => [
                'title' => 'Semua Sistem Operasional',
                'dot' => 'bg-emerald-500',
                'border' => 'border-l-emerald-500 dark:border-l-emerald-500',
                'badge' => 'text-emerald-700 dark:text-emerald-400',
            ],
            'partial' => [
                'title' => 'Sebagian Layanan Mengalami Gangguan',
                'dot' => 'bg-amber-500',
                'border' => 'border-l-amber-500 dark:border-l-amber-500',
                'badge' => 'text-amber-700 dark:text-amber-400',
            ],
            'major' => [
                'title' => 'Gangguan Sistem Mayor',
                'dot' => 'bg-red-500',
                'border' => 'border-l-red-500 dark:border-l-red-500',
                'badge' => 'text-red-700 dark:text-red-400',
            ],
            default => [
                'title' => 'Menunggu Data Pengecekan',
                'dot' => 'bg-zinc-400',
                'border' => 'border-l-zinc-400 dark:border-l-zinc-500',
                'badge' => 'text-zinc-600 dark:text-zinc-400',
            ],
        };

        $periods = [
            '2h' => '2 Jam',
            '24h' => '24 Jam',
            '7d' => '7 Hari',
            '30d' => '30 Hari',
            '90d' => '90 Hari',
            '1y' => '1 Tahun',
        ];

    @endphp

    <div class="space-y-6">

        {{-- Banner Status Global --}}
        <section
            class="rounded-lg border border-zinc-200 dark:border-zinc-800 border-l-[3px] {{ $statusMeta['border'] }} bg-white dark:bg-zinc-950 px-5 py-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $statusMeta['dot'] }}"></span>
                    <div>
                        <h1 class="text-base font-semibold tracking-tight text-zinc-950 dark:text-zinc-50">
                            {{ $statusMeta['title'] }}
                        </h1>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            <span
                                class="font-mono tabular-nums {{ $statusMeta['badge'] }}">{{ $summary['up_now'] }}/{{ $summary['total_sites'] }}</span>
                            layanan aktif merespons normal
                            @if ($summary['down_now'] > 0)
                                · <span class="font-mono tabular-nums text-red-600 dark:text-red-400">{{ $summary['down_now'] }}
                                    down</span>
                            @endif
                        </p>
                    </div>
                </div>

                <div class="text-xs text-zinc-500 dark:text-zinc-400 sm:text-right">
                    <div>Pengecekan terakhir</div>
                    <div class="mt-0.5 font-mono tabular-nums text-zinc-800 dark:text-zinc-200">
                        {{ $summary['last_checked_at'] ? $summary['last_checked_at']->format('d M Y, H:i') . ' WIB' : '—' }}
                    </div>
                </div>
            </div>
        </section>

        {{-- Filter Periode & Arsip Bulanan --}}
        <section class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div
                class="inline-flex w-fit items-center rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 p-1">
                @foreach ($periods as $key => $label)
                    @php $active = $report['period'] === $key && empty($report['month']); @endphp
                    <a href="{{ route('dashboard', ['period' => $key]) }}"
                        class="rounded-md px-3 py-1 text-xs font-medium transition-colors {{ $active ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-950' : 'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-zinc-100' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-2">
                <label for="month-select" class="text-xs text-zinc-500 dark:text-zinc-400">Bulan:</label>
                <select id="month-select" name="month" onchange="this.form.submit()"
                    class="h-8 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-2.5 text-xs font-mono text-zinc-800 dark:text-zinc-200 focus:border-zinc-400 dark:focus:border-zinc-600 focus:outline-none">
                    <option value="">Rentang cepat</option>
                    @foreach ($report['available_months'] as $ym)
                        <option value="{{ $ym }}" @selected($report['month'] === $ym)>
                            {{ \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('F Y') }}
                        </option>
                    @endforeach
                </select>
            </form>
        </section>

        {{-- Strip Metrik KPI (Unified Segmented Grid) --}}
        <section
            class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x-0 sm:divide-x divide-zinc-200 dark:divide-zinc-800 rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950">
            <div class="p-4 sm:p-5">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Uptime Rata-rata</div>
                <div
                    class="mt-2 font-mono text-2xl font-semibold tracking-tight tabular-nums text-zinc-950 dark:text-zinc-50">
                    {{ $summary['avg_uptime'] !== null ? number_format($summary['avg_uptime'], 2) . '%' : '—' }}
                </div>
                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-500">
                    {{ $report['period_label'] }} · bobot setara
                </div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Uptime Berbobot</div>
                <div
                    class="mt-2 font-mono text-2xl font-semibold tracking-tight tabular-nums text-zinc-950 dark:text-zinc-50">
                    {{ $summary['weighted_uptime'] !== null ? number_format($summary['weighted_uptime'], 2) . '%' : '—' }}
                </div>
                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-500">
                    Total bobot: <span class="font-mono tabular-nums">{{ $summary['total_weight'] }}</span>
                </div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Rata-rata Respon</div>
                <div
                    class="mt-2 font-mono text-2xl font-semibold tracking-tight tabular-nums text-zinc-950 dark:text-zinc-50">
                    {{ $summary['avg_ms'] !== null ? number_format($summary['avg_ms']) . ' ms' : '—' }}
                </div>
                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-500">
                    Latensi HTTP seluruh layanan
                </div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Pengecekan Gagal</div>
                <div
                    class="mt-2 font-mono text-2xl font-semibold tracking-tight tabular-nums {{ $summary['down_checks'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-950 dark:text-zinc-50' }}">
                    {{ number_format($summary['down_checks']) }}
                </div>
                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-500">
                    Estimasi ~<span class="font-mono tabular-nums">{{ number_format($summary['downtime_minutes']) }}</span>
                    menit down
                </div>
            </div>
        </section>

        {{-- Grid Status Layanan (Gaya GitHub Status × Nightwatch) --}}
        <section class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold tracking-tight text-zinc-950 dark:text-zinc-50">
                    Status Layanan ({{ count($report['sites']) }})
                </h2>
                <div class="flex items-center gap-4 text-[11px] text-zinc-500 dark:text-zinc-400">
                    <span class="inline-flex items-center gap-1.5"><span
                            class="h-2 w-2 rounded-[2px] bg-emerald-500"></span> Normal</span>
                    <span class="inline-flex items-center gap-1.5"><span
                            class="h-2 w-2 rounded-[2px] bg-amber-400 dark:bg-amber-500"></span> Terganggu</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-[2px] bg-red-500"></span>
                        Down</span>
                    <span class="inline-flex items-center gap-1.5"><span
                            class="h-2 w-2 rounded-[2px] bg-zinc-200 dark:bg-zinc-800"></span> Tanpa data</span>
                </div>
            </div>

            @if (empty($report['sites']))
                <div
                    class="rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-5 py-10 text-center text-sm text-zinc-500">
                    Belum ada website aktif terdaftar. Jalankan <code
                        class="font-mono text-xs">php artisan monitor:import</code>.
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    @foreach ($report['sites'] as $site)
                        <article x-data="{
                                                                bars: @js($site['bars']),
                                                                hoveredIndex: null,
                                                                get activeBar() {
                                                                    return this.hoveredIndex !== null ? this.bars[this.hoveredIndex] : null;
                                                                }
                                                            }"
                            class="rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 p-4 transition-colors hover:border-zinc-300 dark:hover:border-zinc-700">

                            {{-- Header Kartu --}}
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <h3 class="truncate text-sm font-medium text-zinc-950 dark:text-zinc-50">
                                            {{ $site['name'] }}
                                        </h3>
                                        <span
                                            class="shrink-0 rounded border border-zinc-200 dark:border-zinc-800 px-1.5 py-0.5 font-mono text-[10px] text-zinc-500 dark:text-zinc-400">
                                            w:{{ $site['weight'] }}
                                        </span>
                                    </div>
                                    <a href="{{ $site['url'] }}" target="_blank" rel="noopener noreferrer"
                                        class="mt-0.5 block truncate font-mono text-xs text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200">
                                        {{ $site['host'] }}
                                    </a>
                                </div>

                                <div class="shrink-0 text-right">
                                    @if ($site['current_status'] === 'up')
                                        <span
                                            class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                            Operasional
                                        </span>
                                    @elseif ($site['current_status'] === 'down')
                                        <span
                                            class="inline-flex items-center gap-1.5 text-xs font-medium text-red-600 dark:text-red-400">
                                            <span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>
                                            Down
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-500">
                                            <span class="h-1.5 w-1.5 rounded-full bg-zinc-400"></span>
                                            Belum dicek
                                        </span>
                                    @endif

                                    <div class="mt-0.5 font-mono text-[11px] tabular-nums text-zinc-500 dark:text-zinc-400">
                                        @if ($site['latest_ms'] !== null)
                                            {{ $site['latest_ms'] }} ms
                                        @elseif ($site['latest_http_code'])
                                            HTTP {{ $site['latest_http_code'] }}
                                        @else
                                            —
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- Deretan Bar Uptime --}}
                            <div class="mt-4 flex h-7 items-center gap-[2px]" @mouseleave="hoveredIndex = null">
                                @foreach ($site['bars'] as $idx => $bar)
                                    @php
                                        $barColor = match ($bar['status']) {
                                            'up' => 'bg-emerald-500 dark:bg-emerald-500/90',
                                            'degraded' => 'bg-amber-400 dark:bg-amber-500',
                                            'down' => 'bg-red-500',
                                            default => 'bg-zinc-200 dark:bg-zinc-800',
                                        };
                                    @endphp
                                    <div @mouseenter="hoveredIndex = {{ $idx }}"
                                        :class="hoveredIndex !== null && hoveredIndex !== {{ $idx }} ? 'opacity-40' : 'opacity-100'"
                                        class="h-full flex-1 cursor-crosshair rounded-[2px] transition-opacity duration-100 {{ $barColor }}">
                                    </div>
                                @endforeach
                            </div>

                            {{-- Legenda / Detail Slot saat Hover --}}
                            <div
                                class="mt-2.5 flex min-h-[18px] items-center justify-between gap-2 text-[11px] text-zinc-500 dark:text-zinc-400">
                                <template x-if="!activeBar">
                                    <div class="flex w-full items-center justify-between gap-2">
                                        <span>{{ $report['start_label'] }}</span>
                                        <span class="font-mono tabular-nums text-zinc-700 dark:text-zinc-300">
                                            {{ $site['uptime'] !== null ? number_format($site['uptime'], 2) . '% uptime' : 'Belum ada data' }}
                                        </span>
                                        <span>{{ $report['end_label'] }}</span>
                                    </div>
                                </template>

                                <template x-if="activeBar">
                                    <div class="flex w-full items-center justify-between gap-2 font-mono tabular-nums">
                                        <span class="truncate text-zinc-700 dark:text-zinc-200" x-text="activeBar.label"></span>
                                        <span class="shrink-0" :class="{
                                                                                  'text-emerald-600 dark:text-emerald-400': activeBar.status === 'up',
                                                                                  'text-amber-600 dark:text-amber-400': activeBar.status === 'degraded',
                                                                                  'text-red-600 dark:text-red-400': activeBar.status === 'down',
                                                                                  'text-zinc-400': activeBar.status === 'empty'
                                                                              }" x-text="activeBar.total > 0
                                                                                  ? `${activeBar.uptime.toFixed(2)}% (${activeBar.up}/${activeBar.total} cek${activeBar.down > 0 ? ', ~' + activeBar.downtime_minutes + 'm down' : ''})`
                                                                                  : 'Belum ada data'">
                                        </span>
                                    </div>
                                </template>
                            </div>

                            @if ($site['current_status'] === 'down' && $site['latest_error'])
                                <div
                                    class="mt-3 truncate rounded border border-red-200 dark:border-red-900/60 bg-red-50/70 dark:bg-red-950/30 px-2.5 py-1.5 font-mono text-[11px] text-red-700 dark:text-red-300">
                                    {{ $site['latest_error'] }}
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Riwayat Insiden Terbaru --}}
        <section class="space-y-3">
            <h2 class="text-sm font-semibold tracking-tight text-zinc-950 dark:text-zinc-50">
                Riwayat Gangguan · {{ $report['period_label'] }}
            </h2>

            <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950">
                @if ($report['incidents']->isEmpty())
                    <div class="px-4 py-4 text-xs text-zinc-500 dark:text-zinc-400">
                        Tidak ada insiden tercatat pada periode ini.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead
                                class="border-b border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/60 text-zinc-500 dark:text-zinc-400">
                                <tr>
                                    <th class="px-4 py-2.5 font-medium">Waktu (WIB)</th>
                                    <th class="px-4 py-2.5 font-medium">Layanan</th>
                                    <th class="px-4 py-2.5 font-medium">HTTP</th>
                                    <th class="px-4 py-2.5 font-medium">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800/80">
                                @foreach ($report['incidents'] as $incident)
                                    <tr>
                                        <td
                                            class="whitespace-nowrap px-4 py-2.5 font-mono tabular-nums text-zinc-600 dark:text-zinc-400">
                                            {{ $incident->checked_at->format('d M Y H:i') }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">
                                            {{ $incident->website?->name ?? '—' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-2.5 font-mono text-zinc-600 dark:text-zinc-400">
                                            {{ $incident->http_code ?? 'ERR' }}
                                        </td>
                                        <td class="max-w-md truncate px-4 py-2.5 font-mono text-red-600 dark:text-red-400"
                                            title="{{ $incident->error_message }}">
                                            {{ $incident->error_message ?? 'Gagal terhubung' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

    </div>
@endsection