<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BookingController;

Route::middleware(['auth:api'])->group(function () {
    Route::post('/booking', [BookingController::class, 'store']);
    Route::get('/booking/{id}', [BookingController::class, 'show']);
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::get('/bookings/user/{userId}', [BookingController::class, 'userBookings']);
    Route::put('/booking/{id}', [BookingController::class, 'update']);
    Route::delete('/booking/{id}', [BookingController::class, 'destroy']);
    Route::post('/booking/{id}/cancel', [BookingController::class, 'cancel']);
});

Route::get('/health', function () {
    return response()->json([
        'status' => 'healthy',
        'service' => 'booking-api',
        'timestamp' => now()->toIso8601String(),
    ]);
});
