<?php
// routes/api.php - Simplified

use App\Http\Controllers\API\DeliveryController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;

// Authentication
Route::post('v1/auth/login', [AuthController::class, 'login']);

// Main API endpoint - what NPS actually needs
Route::middleware(['auth:api'])->group(function () {
    Route::get('v1/delivery-report/{waybill_number}', [DeliveryController::class, 'getDeliveryReport']);
    Route::get('v1/user', [AuthController::class, 'user']);
});

// Health check
Route::get('v1/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toISOString()
    ]);
});
