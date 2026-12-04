<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// --- Webhooks des prestataires (signature vérifiée par middleware, aucune authentification utilisateur) ---
Route::post('webhooks/feexpay', [WebhookController::class, 'feexpay'])->middleware('feexpay.signature');
Route::post('webhooks/paystack', [WebhookController::class, 'paystack'])->middleware('paystack.signature');

// --- Authentification ---
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

// --- Utilisateur connecté ---
Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {
    Route::get('wallet', [WalletController::class, 'show']);
    Route::get('wallet/methods', [WalletController::class, 'methods']);
    Route::post('wallet/deposits', [DepositController::class, 'store'])->middleware('throttle:10,1');
    Route::get('wallet/deposits/{deposit}', [DepositController::class, 'show'])->whereUuid('deposit')->middleware('throttle:60,1');
});
