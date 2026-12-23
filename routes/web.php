<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/sync/export', [SyncController::class, 'export'])->name('sync.export');

