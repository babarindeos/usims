<?php

use App\Modules\Exams\Http\Controllers\ExamController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('exam-venues', [ExamController::class, 'venues']);
    Route::post('exam-venues', [ExamController::class, 'saveVenue']);
    Route::patch('exam-venues/{venue}', [ExamController::class, 'saveVenue'])->whereNumber('venue');
    Route::get('semesters/{semester}/exams', [ExamController::class, 'index'])->whereNumber('semester');
    Route::post('semesters/{semester}/exams/publish', [ExamController::class, 'publish'])->whereNumber('semester');
    Route::post('exams', [ExamController::class, 'store']);
    Route::patch('exams/{paper}', [ExamController::class, 'update']);
    Route::delete('exams/{paper}', [ExamController::class, 'destroy']);
    Route::get('exams/{paper}/attendance', [ExamController::class, 'attendance']);
    Route::post('exams/{paper}/invigilators', [ExamController::class, 'addInvigilator']);
    Route::delete('exams/{paper}/invigilators/{invigilator}', [ExamController::class, 'removeInvigilator'])->whereNumber('invigilator');
    Route::get('my/exams', [ExamController::class, 'mine']);
});
