<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ShipmentController;
use Illuminate\Support\Facades\Route;

// Dashboard
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// Shipments Full Lifecycle (Steps 1-5)
Route::prefix('shipments')->name('shipments.')->group(function () {
    Route::get('/', [ShipmentController::class, 'index'])->name('index');
    Route::get('/create', [ShipmentController::class, 'create'])->name('create');
    Route::post('/', [ShipmentController::class, 'store'])->name('store');
    Route::post('/sync-all', [ShipmentController::class, 'syncAll'])->name('sync-all');

    Route::get('/{shipment}', [ShipmentController::class, 'show'])->name('show');
    Route::delete('/{shipment}', [ShipmentController::class, 'destroy'])->name('destroy');

    // Step 2: Confirm Booking & Auto Route
    Route::get('/{shipment}/confirm-booking', [ShipmentController::class, 'confirmBookingForm'])->name('confirm-booking.form');
    Route::post('/{shipment}/confirm-booking', [ShipmentController::class, 'confirmBooking'])->name('confirm-booking.store');

    // Step 3: Part List Management & Confirmation
    Route::post('/{shipment}/parts', [ShipmentController::class, 'addPart'])->name('parts.add');
    Route::delete('/{shipment}/parts/{shipmentPart}', [ShipmentController::class, 'removePart'])->name('parts.remove');
    Route::post('/{shipment}/confirm-parts', [ShipmentController::class, 'confirmParts'])->name('parts.confirm');

    // Step 4: Status & Multi-Leg ETD/ATD/ETA/ATA Updates
    Route::post('/{shipment}/status', [ShipmentController::class, 'updateStatus'])->name('status.update');
    Route::post('/{shipment}/legs/{leg}', [ShipmentController::class, 'updateLeg'])->name('legs.update');
    Route::post('/{shipment}/auto-sync', [ShipmentController::class, 'autoSync'])->name('auto-sync');
    Route::post('/{shipment}/sync-ais', [ShipmentController::class, 'syncAis'])->name('sync-ais');
});

// Step 5: Shipment Journey History & Audit Logs
Route::get('/logs', [LogController::class, 'index'])->name('logs.index');

// Step 6: Delay & Schedule Anomaly Notifications / Alerts
Route::prefix('alerts')->name('alerts.')->group(function () {
    Route::get('/', [AlertController::class, 'index'])->name('index');
    Route::post('/scan', [AlertController::class, 'scan'])->name('scan');
    Route::post('/{alert}/acknowledge', [AlertController::class, 'acknowledge'])->name('acknowledge');
    Route::post('/{alert}/resolve', [AlertController::class, 'resolve'])->name('resolve');
});

// Step 7: Dedicated Vessel Monitoring Display (TV / Control Room Mode)
Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.display');
Route::get('/monitoring2', [MonitoringController::class, 'display2'])->name('monitoring.display2');
Route::post('/monitoring/sync-ais', [MonitoringController::class, 'syncAisAll'])->name('monitoring.sync-ais');

// Master Data (Parts, Vessels, Ports, Auto-Route Templates)
Route::prefix('master')->name('master.')->group(function () {
    Route::get('/parts', [MasterDataController::class, 'parts'])->name('parts');
    Route::post('/parts', [MasterDataController::class, 'storePart'])->name('parts.store');
    Route::get('/vessels-routes', [MasterDataController::class, 'vesselsAndRoutes'])->name('vessels-routes');
    Route::post('/ports', [MasterDataController::class, 'storePort'])->name('ports.store');
    Route::post('/vessels', [MasterDataController::class, 'storeVessel'])->name('vessels.store');
    Route::post('/routes', [MasterDataController::class, 'storeRouteTemplate'])->name('routes.store');
    Route::post('/contract-liners', [MasterDataController::class, 'storeContractLiner'])->name('contract-liners.store');
    Route::delete('/contract-liners/{contractLiner}', [MasterDataController::class, 'destroyContractLiner'])->name('contract-liners.destroy');
});

// Internal JSON APIs (Auto-Route Suggestion & Monitoring Real-Time Feed)
Route::prefix('api')->name('api.')->group(function () {
    Route::get('/routes/suggest', [MonitoringController::class, 'suggestRoute'])->name('routes.suggest');
    Route::get('/monitoring/feed', [MonitoringController::class, 'feed'])->name('monitoring.feed');
});
