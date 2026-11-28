<?php

use App\Modules\Registration\Http\Controllers\MyRegistrationController;
use App\Modules\Registration\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('my/registration', [MyRegistrationController::class, 'show']);
    Route::put('my/registration/{semester}/courses', [MyRegistrationController::class, 'select'])->whereNumber('semester');
    Route::post('my/registration/{semester}/submit', [MyRegistrationController::class, 'submit'])->whereNumber('semester');
    Route::post('my/registration/{semester}/changes', [MyRegistrationController::class, 'change'])->whereNumber('semester');

    Route::get('registrations', [RegistrationController::class, 'index']);
    Route::get('registrations/{registration}', [RegistrationController::class, 'show']);
    Route::post('registrations/{registration}/exception', [RegistrationController::class, 'exception']);
    Route::get('registrations/{registration}/form', [RegistrationController::class, 'form']);
    Route::get('registration-policies', [RegistrationController::class, 'policies']);
    Route::post('registration-policies', [RegistrationController::class, 'savePolicy']);
    Route::patch('registration-policies/{policy}', [RegistrationController::class, 'savePolicy'])->whereNumber('policy');
});
