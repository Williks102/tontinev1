<?php

use App\Http\Controllers\Admin\AdminBubbleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BubbleController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// --- Webhooks des prestataires (signature vérifiée par middleware, aucune authentification utilisateur) ---
Route::post('webhooks/feexpay', [WebhookController::class, 'feexpay'])->middleware('feexpay.signature');
Route::post('webhooks/paystack', [WebhookController::class, 'paystack'])->middleware('paystack.signature');

// --- Authentification ---
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1,register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');

    Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

// --- Utilisateur connecté ---
Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {
    Route::get('wallet', [WalletController::class, 'show']);
    Route::get('wallet/methods', [WalletController::class, 'methods']);
    Route::post('wallet/deposits', [DepositController::class, 'store'])->middleware('throttle:10,1,deposit-create');
    Route::get('wallet/deposits/{deposit}', [DepositController::class, 'show'])->whereUuid('deposit')->middleware('throttle:60,1,deposit-show');

    // Carte d'épargne individuelle
    Route::get('cards', [CardController::class, 'index']);
    Route::post('cards', [CardController::class, 'store'])->middleware('throttle:20,1,card-create');
    Route::get('cards/{card}', [CardController::class, 'show'])->whereUuid('card');
    Route::post('cards/{card}/pay', [CardController::class, 'pay'])->whereUuid('card')->middleware('throttle:60,1,card-pay');
    Route::post('cards/{card}/withdraw', [CardController::class, 'withdraw'])->whereUuid('card')->middleware('throttle:10,1,card-withdraw');

    // Bulle collective
    Route::get('bubbles', [BubbleController::class, 'index']);
    Route::get('bubbles/{bubble}', [BubbleController::class, 'show'])->whereUuid('bubble');
    Route::post('bubbles/{bubble}/join', [BubbleController::class, 'join'])->whereUuid('bubble')->middleware('throttle:20,1,bubble-join');
    Route::post('bubbles/{bubble}/leave', [BubbleController::class, 'leave'])->whereUuid('bubble')->middleware('throttle:20,1,bubble-leave');
    Route::post('bubbles/{bubble}/cycles/{cycle}/pay', [BubbleController::class, 'payCycle'])->whereUuid('bubble')->whereNumber('cycle')->middleware('throttle:60,1,bubble-pay');

    // Administration (rôle admin requis en plus du jeton)
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('bubbles', [AdminBubbleController::class, 'index']);
        Route::post('bubbles', [AdminBubbleController::class, 'store'])->middleware('throttle:30,1,admin-bubble-create');
        Route::post('bubbles/{bubble}/start', [AdminBubbleController::class, 'start'])->whereUuid('bubble');
        Route::post('bubbles/{bubble}/cancel', [AdminBubbleController::class, 'cancel'])->whereUuid('bubble');
        Route::post('bubbles/{bubble}/cycles/{cycle}/close', [AdminBubbleController::class, 'closeCycle'])->whereUuid('bubble')->whereNumber('cycle');
    });
});
