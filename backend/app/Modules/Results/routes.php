<?php

use App\Modules\Results\Http\Controllers\AcademicRecordController;
use App\Modules\Results\Http\Controllers\ResultsConfigController;
use App\Modules\Results\Http\Controllers\ResultSheetController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('my/teaching', [ResultSheetController::class, 'teaching']);
    Route::get('offerings/{offering}/results', [ResultSheetController::class, 'forOffering']);
    Route::put('offerings/{offering}/results', [ResultSheetController::class, 'save']);
    Route::post('offerings/{offering}/results/submit', [ResultSheetController::class, 'submit']);
    Route::get('result-sheets', [ResultSheetController::class, 'index']);
    Route::post('result-sheets/publish', [ResultSheetController::class, 'publish']);
    Route::get('result-sheets/{sheet}', [ResultSheetController::class, 'show']);

    Route::get('my/results', [AcademicRecordController::class, 'mine']);
    Route::get('students/{student}/academic-record', [AcademicRecordController::class, 'student']);
    Route::post('student-results/{result}/amendments', [AcademicRecordController::class, 'requestAmendment']);
    Route::get('result-amendments', [AcademicRecordController::class, 'amendments']);

    Route::get('results-config', [ResultsConfigController::class, 'index']);
    Route::post('grading-scales', [ResultsConfigController::class, 'saveScale']);
    Route::put('grading-scales/{scale}', [ResultsConfigController::class, 'saveScale'])->whereNumber('scale');
    Route::post('assessment-schemes', [ResultsConfigController::class, 'saveScheme']);
    Route::put('assessment-schemes/{scheme}', [ResultsConfigController::class, 'saveScheme'])->whereNumber('scheme');
    Route::post('result-policies', [ResultsConfigController::class, 'savePolicy']);
    Route::patch('result-policies/{policy}', [ResultsConfigController::class, 'savePolicy'])->whereNumber('policy');
});
