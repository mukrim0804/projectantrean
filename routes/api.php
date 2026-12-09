<?php

use App\Http\Controllers\BookingController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');

Route::prefix('booking')->name('api.booking.')->group(function (): void {
    Route::get('/state', [BookingController::class, 'state'])
        ->middleware('throttle:booking-state')
        ->name('state');

    Route::post('/store', [BookingController::class, 'store'])
        ->middleware(['throttle:booking-api-write', 'throttle:booking-create'])
        ->name('store');

    Route::delete('/{booking}', [BookingController::class, 'cancel'])
        ->whereNumber('booking')
        ->middleware(['throttle:booking-api-write', 'throttle:booking-cancel'])
        ->name('cancel');

    Route::post('/reset', [BookingController::class, 'reset'])
        ->middleware(['throttle:booking-api-write', 'throttle:booking-reset'])
        ->name('reset');
});
