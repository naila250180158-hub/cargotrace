<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CarrierController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExceptionController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\TrackingController;
use Illuminate\Support\Facades\Route;

// Everything here is prefixed with /api automatically.

// ---- Public (rate limited) ---------------------------------------------------
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('api.register');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('api.login');

// ---- Authenticated (Sanctum bearer token) -------------------------------------
Route::middleware('auth:sanctum')->name('api.')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('user', [AuthController::class, 'user'])->name('user');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // index, store, show, update (PUT|PATCH), destroy
    Route::apiResource('shipments', ShipmentController::class);

    Route::get('shipments/{shipment}/tracking', [TrackingController::class, 'index'])->name('shipments.tracking.index');
    Route::post('shipments/{shipment}/tracking', [TrackingController::class, 'store'])->name('shipments.tracking.store');

    Route::get('shipments/{shipment}/exceptions', [ExceptionController::class, 'index'])->name('shipments.exceptions.index');
    Route::post('shipments/{shipment}/exceptions', [ExceptionController::class, 'store'])->name('shipments.exceptions.store');
    Route::patch('exceptions/{exception}', [ExceptionController::class, 'update'])->name('exceptions.update');

    Route::apiResource('carriers', CarrierController::class)->only(['index', 'store', 'show']);
    Route::apiResource('locations', LocationController::class)->only(['index', 'store', 'show']);
});
