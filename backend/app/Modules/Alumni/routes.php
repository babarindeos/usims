<?php

use App\Modules\Alumni\Http\Controllers\AlumniController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('my/alumni', [AlumniController::class, 'mine']);
    Route::patch('my/alumni', [AlumniController::class, 'updateMine']);
    Route::get('alumni', [AlumniController::class, 'index']);
    Route::get('alumni/{alumnus}', [AlumniController::class, 'show']);
    Route::patch('alumni/{alumnus}', [AlumniController::class, 'update']);
    Route::post('alumni/{alumnus}/engagements', [AlumniController::class, 'engage']);
});
