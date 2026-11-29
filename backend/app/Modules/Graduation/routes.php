<?php

use App\Modules\Graduation\Http\Controllers\GraduationConfigController;
use App\Modules\Graduation\Http\Controllers\GraduationController;
use App\Modules\Graduation\Http\Controllers\TranscriptController;
use Illuminate\Support\Facades\Route;

Route::get('verify/transcripts/{code}', [TranscriptController::class, 'verify'])->middleware('throttle:30,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('graduation-config', [GraduationConfigController::class, 'index']);
    Route::put('graduation-config/number-formats', [GraduationConfigController::class, 'saveFormats']);
    Route::post('degree-class-schemes', [GraduationConfigController::class, 'saveScheme']);
    Route::put('degree-class-schemes/{scheme}', [GraduationConfigController::class, 'saveScheme'])->whereNumber('scheme');
    Route::post('graduation-policies', [GraduationConfigController::class, 'savePolicy']);
    Route::patch('graduation-policies/{policy}', [GraduationConfigController::class, 'savePolicy'])->whereNumber('policy');
    Route::post('graduation-clearance-units', [GraduationConfigController::class, 'saveUnit']);
    Route::patch('graduation-clearance-units/{unit}', [GraduationConfigController::class, 'saveUnit'])->whereNumber('unit');

    Route::get('my/graduation', [GraduationController::class, 'mine']);
    Route::get('students/{student}/graduation-eligibility', [GraduationController::class, 'eligibility']);
    Route::get('graduation-candidates', [GraduationController::class, 'candidates']);
    Route::post('graduation-candidates', [GraduationController::class, 'nominate']);
    Route::post('graduation-candidates/bulk', [GraduationController::class, 'nominateMany']);
    Route::get('graduation-candidates/{candidate}', [GraduationController::class, 'showCandidate']);
    Route::post('graduation-candidates/{candidate}/withdraw', [GraduationController::class, 'withdraw']);
    Route::get('graduation-clearances', [GraduationController::class, 'clearances']);
    Route::post('graduation-clearances/{clearance}', [GraduationController::class, 'decide'])->whereNumber('clearance');
    Route::get('graduation-lists', [GraduationController::class, 'lists']);
    Route::post('graduation-lists', [GraduationController::class, 'createList']);
    Route::get('graduation-lists/{list}', [GraduationController::class, 'showList']);
    Route::post('graduation-lists/{list}/candidates', [GraduationController::class, 'addToList']);
    Route::delete('graduation-lists/{list}/candidates/{candidate}', [GraduationController::class, 'removeFromList']);
    Route::post('graduation-lists/{list}/submit', [GraduationController::class, 'submitList']);
    Route::get('degree-awards', [GraduationController::class, 'awards']);
    Route::post('degree-awards/{award}/certificate', [GraduationController::class, 'certificate']);

    Route::get('students/{student}/transcripts', [TranscriptController::class, 'index']);
    Route::post('students/{student}/transcripts', [TranscriptController::class, 'issue']);
    Route::get('transcripts/{transcript}', [TranscriptController::class, 'show']);
    Route::post('transcripts/{transcript}/revoke', [TranscriptController::class, 'revoke']);
});
