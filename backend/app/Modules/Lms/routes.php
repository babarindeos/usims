<?php

use App\Modules\Lms\Http\Controllers\MoodleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('integrations/moodle')->group(function () {
    Route::get('/', [MoodleController::class, 'status']);
    Route::get('events', [MoodleController::class, 'events']);
    Route::post('events/retry', [MoodleController::class, 'retry']);
    Route::post('events/{event}/retry', [MoodleController::class, 'retry']);
    Route::post('reconcile', [MoodleController::class, 'reconcile']);
    Route::patch('settings', [MoodleController::class, 'updateSettings']);
});
