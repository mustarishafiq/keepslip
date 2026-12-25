<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TaxController;
use App\Http\Middleware\OwnerOnly;
use Illuminate\Support\Facades\Route;

Route::get('/setup', [AccessController::class, 'show']);
Route::get('/login', [AccessController::class, 'show']);
Route::post('/setup', [AccessController::class, 'setup']);
Route::post('/login', [AccessController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(OwnerOnly::class)->group(function () {
    Route::get('/', [ReceiptController::class, 'home']);
    Route::get('/receipts', [ReceiptController::class, 'index']);
    Route::get('/warranties', [ReceiptController::class, 'warranties']);
    Route::post('/receipts', [ReceiptController::class, 'store']);
    Route::post('/receipts/sample', [ReceiptController::class, 'sample']);
    Route::put('/receipts/{id}', [ReceiptController::class, 'update'])->whereNumber('id');
    Route::delete('/receipts/{id}', [ReceiptController::class, 'destroy'])->whereNumber('id');
    Route::post('/receipts/{id}/retry', [ReceiptController::class, 'retry'])->whereNumber('id');
    Route::get('/receipts/{id}/photo', [ReceiptController::class, 'photo'])->whereNumber('id');

    Route::get('/tax', [TaxController::class, 'show']);
    Route::put('/tax/country', [TaxController::class, 'country']);
    Route::put('/tax/receipts/{id}', [TaxController::class, 'decide'])->whereNumber('id');
    Route::get('/tax/{year}/{file}', [TaxController::class, 'download'])->whereNumber('year')->whereIn('file', ['pack.zip', 'receipts.csv']);

    Route::get('/settings', [SettingsController::class, 'show']);
    Route::put('/reminders', [SettingsController::class, 'reminders']);
    Route::put('/telegram', [SettingsController::class, 'telegram']);
    Route::put('/reader', [SettingsController::class, 'reader']);
    Route::post('/invite', [SettingsController::class, 'invite']);
    Route::delete('/people/{user}', [SettingsController::class, 'remove']);
    Route::put('/password', [AccessController::class, 'change'])->middleware('throttle:10,1');
    Route::post('/logout', [AccessController::class, 'logout']);
});
