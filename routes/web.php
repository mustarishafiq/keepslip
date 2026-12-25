<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\SettingsController;
use App\Http\Middleware\OwnerOnly;
use Illuminate\Support\Facades\Route;

Route::get('/setup', [AccessController::class, 'show']);
Route::get('/login', [AccessController::class, 'show']);
Route::post('/setup', [AccessController::class, 'setup']);
Route::post('/login', [AccessController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(OwnerOnly::class)->group(function () {
    Route::get('/', [SettingsController::class, 'show']);
    Route::put('/telegram', [SettingsController::class, 'telegram']);
    Route::put('/reader', [SettingsController::class, 'reader']);
    Route::post('/invite', [SettingsController::class, 'invite']);
    Route::delete('/people/{user}', [SettingsController::class, 'remove']);
    Route::put('/password', [AccessController::class, 'change'])->middleware('throttle:10,1');
    Route::post('/logout', [AccessController::class, 'logout']);
});
