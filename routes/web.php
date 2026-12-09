<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister']);
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::get('/', [GenerationController::class, 'index']);
    Route::get('/estimate', [GenerationController::class, 'estimate']);
    Route::post('/generations', [GenerationController::class, 'store']);
    Route::post('/logout', [AuthController::class, 'logout']);
});
