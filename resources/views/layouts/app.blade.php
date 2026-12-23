<!DOCTYPE html>
<html lang="id" class="h-full antialiased">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Batam Uptime Monitor')</title>

    <script>
        (function () {
            const stored = localStorage.getItem('batam-monitor-theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (stored === 'dark' || (!stored && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap"
        rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'sans-serif'],
                        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace'],
                    },
                },
            },
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
</head>

<body
    class="min-h-full bg-zinc-50 text-zinc-900 dark:bg-[#09090b] dark:text-zinc-100 font-sans selection:bg-zinc-900 selection:text-white dark:selection:bg-zinc-100 dark:selection:text-zinc-950">

    <header
        class="sticky top-0 z-30 h-14 border-b border-zinc-200 dark:border-zinc-800 bg-white/95 dark:bg-[#09090b]/95 backdrop-blur-sm">
        <div class="mx-auto flex h-full max-w-6xl items-center justify-between px-4 sm:px-6">
            <div class="flex items-center gap-6">
                <a href="{{ route('dashboard') }}"
                    class="flex items-center gap-2.5 text-sm font-semibold tracking-tight text-zinc-950 dark:text-zinc-50">
                    <span
                        class="flex h-5 w-5 items-center justify-center rounded border border-zinc-300 dark:border-zinc-700 bg-zinc-100 dark:bg-zinc-900">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                    </span>
                    <span>Batam Uptime</span>
                    <span
                        class="hidden sm:inline-block rounded border border-zinc-200 dark:border-zinc-800 px-1.5 py-0.5 font-mono text-[10px] font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                        Internal
                    </span>
                </a>

                <nav class="flex items-center gap-1 text-sm">
                    <a href="{{ route('dashboard') }}"
                        class="rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('dashboard') ? 'bg-zinc-100 text-zinc-950 dark:bg-zinc-900 dark:text-zinc-50' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' }}">
                        Status
                    </a>
                </nav>
            </div>

            <div class="flex items-center gap-2" x-data="{
                     isDark: document.documentElement.classList.contains('dark'),
                     toggle() {
                         this.isDark = !this.isDark;
                         document.documentElement.classList.toggle('dark', this.isDark);
                         localStorage.setItem('batam-monitor-theme', this.isDark ? 'dark' : 'light');
                     }
                 }">
                <button type="button" @click="toggle()"
                    :aria-label="isDark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-2.5 text-xs font-medium text-zinc-600 dark:text-zinc-300 hover:border-zinc-300 dark:hover:border-zinc-700 hover:text-zinc-950 dark:hover:text-zinc-50 transition-colors">
                    <svg x-show="isDark" x-cloak class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="4" />
                        <path
                            d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
                    </svg>
                    <svg x-show="!isDark" x-cloak class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
                    </svg>
                    <span x-text="isDark ? 'Terang' : 'Gelap'"></span>
                </button>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        @yield('content')
    </main>

    <footer class="mx-auto max-w-6xl border-t border-zinc-200 dark:border-zinc-800/80 px-4 py-6 sm:px-6">
        <div
            class="flex flex-col gap-1 text-xs text-zinc-500 dark:text-zinc-500 sm:flex-row sm:items-center sm:justify-between">
            <span>Diskominfo Kota Batam · Bidang Penyelenggaraan E-Government</span>
            <span class="font-mono">Interval cek: 5 menit · WIB (Asia/Jakarta)</span>
        </div>
    </footer>

</body>

</html>