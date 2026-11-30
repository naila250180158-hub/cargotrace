<?php

use App\Http\Controllers\Web\AuditLogController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CarrierController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\ExceptionController;
use App\Http\Controllers\Web\LocationController;
use App\Http\Controllers\Web\LookupController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\PublicTrackingController;
use App\Http\Controllers\Web\ShipmentController;
use App\Http\Controllers\Web\TrackingController;
use App\Http\Controllers\Web\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// ---- Public tracking portal (no login, rate limited, non-sensitive data only) -----
Route::middleware('throttle:lookup')->group(function () {
    Route::get('/track', [PublicTrackingController::class, 'index'])->name('track');
    Route::get('/track/{number}/map', [PublicTrackingController::class, 'mapData'])->name('track.map');
});

// ---- Interface language (works before and after login) -----------------------
Route::post('/language/{locale}', function (\Illuminate\Http\Request $request, string $locale) {
    $request->session()->put('locale', $locale);

    return back();
})->whereIn('locale', \App\Http\Middleware\SetLocale::SUPPORTED)->name('language.switch');

// ---- Guests ------------------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});

// ---- Logged in (every role) --------------------------------------------------
Route::middleware('auth')->group(function () {
    Route::post('/preferences/currency', function (\Illuminate\Http\Request $request) {
        $data = $request->validate(['currency' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\Money::codes())]]);
        $request->session()->put('display_currency', $data['currency'] ?? null);

        return back();
    })->name('preferences.currency');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
    Route::view('/live-tracker', 'live.index')->name('live');
    Route::get('/dashboard/map', [DashboardController::class, 'map'])->name('dashboard.map');

    // Shipments: authorization is enforced by ShipmentPolicy inside the controller + form requests.
    Route::resource('shipments', ShipmentController::class);
    Route::get('/shipments/{shipment}/map-data', [ShipmentController::class, 'mapData'])->name('shipments.map-data');
    Route::get('/shipments/{shipment}/weather', [ShipmentController::class, 'weather'])->name('shipments.weather');

    Route::post('/shipments/{shipment}/tracking', [TrackingController::class, 'store'])->name('shipments.tracking.store');
    Route::post('/shipments/{shipment}/exceptions', [ExceptionController::class, 'store'])->name('shipments.exceptions.store');
    Route::patch('/exceptions/{exception}', [ExceptionController::class, 'update'])->name('exceptions.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'read'])->name('notifications.read');

    // ---- Staff only ------------------------------------------------------------
    Route::middleware('role:admin,operator')->group(function () {
        Route::get('/geocode', [LookupController::class, 'geocode'])->middleware('throttle:lookup')->name('geocode');
    });

    // ---- Administrator only ----------------------------------------------------
    Route::middleware('role:admin')->group(function () {
        Route::resource('carriers', CarrierController::class)->only(['index', 'store', 'edit', 'update', 'destroy']);
        Route::resource('locations', LocationController::class)->only(['index', 'store', 'edit', 'update', 'destroy']);
        Route::resource('users', UserController::class)->except(['show']);
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
    });
});
