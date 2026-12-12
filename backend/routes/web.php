<?php

use App\Modules\Identity\Http\Controllers\OidcController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Institutional sign-on (OpenID Connect). Web routes, so the session holds state, nonce and PKCE verifier.
Route::get('/auth/oidc/redirect', [OidcController::class, 'redirect'])->middleware('throttle:30,1');
Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->middleware('throttle:30,1');
