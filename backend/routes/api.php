<?php

// Module routes are registered under /api/v1 by App\Modules\Core\Providers\ModuleServiceProvider.

use App\Modules\Core\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', [HealthController::class, 'ping'])->middleware('throttle:60,1');
    Route::get('system/health', [HealthController::class, 'report'])->middleware('auth:sanctum');
});
