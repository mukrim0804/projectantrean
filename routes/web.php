<?php

use App\Http\Controllers\ApiDocsController;
use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BookingController::class, 'index'])->name('booking.index');
Route::get('/lang/{locale}', [BookingController::class, 'switchLocale'])
    ->whereIn('locale', ['id', 'en'])
    ->name('locale.switch');

Route::get('/docs/openapi.json', [ApiDocsController::class, 'spec'])->name('docs.openapi');
Route::get('/docs/api', [ApiDocsController::class, 'ui'])->name('docs.api');

Route::prefix('booking')->name('booking.')->group(function (): void {
    Route::get('/state', [BookingController::class, 'state'])
        ->middleware('throttle:booking-state')
        ->name('state');

    Route::post('/store', [BookingController::class, 'store'])
        ->middleware('throttle:booking-create')
        ->name('store');

    Route::delete('/{booking}', [BookingController::class, 'cancel'])
        ->whereNumber('booking')
        ->middleware('throttle:booking-cancel')
        ->name('cancel');

    Route::post('/reset', [BookingController::class, 'reset'])
        ->middleware('throttle:booking-reset')
        ->name('reset');
});
