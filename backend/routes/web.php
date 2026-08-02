<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SocialAuthController;

Route::get('/', function () {
    return response()->json(['status' => 'ok', 'message' => 'SocialLink API']);
});

Route::get('/auth/facebook', [SocialAuthController::class, 'redirect']);
Route::get('/auth/facebook/callback', [SocialAuthController::class, 'callback']);

Route::get(
    '/auth/instagram',
    [SocialAuthController::class, 'redirectInstagram']
);

Route::get(
    '/auth/instagram/callback',
    [SocialAuthController::class, 'callbackInstagram']
);