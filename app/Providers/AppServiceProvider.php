<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        try {
            if (DB::connection()->getDriverName() === "sqlite") {
                DB::statement("PRAGMA journal_mode=WAL");
                DB::statement("PRAGMA synchronous:normal");
                DB::statement("PRAGMA busy_timeout=5000");
            }
        } catch (\Throwable) {
            //
        }
    }
}
