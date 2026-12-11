<?php

use App\Http\Controllers\Admin\AdminBubbleController;
use App\Http\Controllers\Admin\AdminInsightsController;
use App\Http\Controllers\Admin\AdminMfaController;
use App\Http\Controllers\Admin\AdminStatsController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminWithdrawalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\OtpController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\Admin\AdminSupportController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminIdentityController;
use App\Http\Controllers\BubbleController;
use App\Http\Controllers\BubbleDiscoverController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\Admin\AdminCardController;
use App\Http\Controllers\Admin\AdminDepositController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\WithdrawalController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// --- Webhooks des prestataires (signature vérifiée par middleware, aucune authentification utilisateur) ---
Route::post('webhooks/feexpay', [WebhookController::class, 'feexpay'])->middleware('feexpay.signature');
Route::post('webhooks/paystack', [WebhookController::class, 'paystack'])->middleware('paystack.signature');

// --- Configuration publique de l'application (mise à jour forcée) ---
Route::get('config', fn () => response()->json([
    'min_version' => config('tontine.min_app_version') ?: null,
    'store_url' => config('tontine.app_store_url') ?: null,
    'withdrawal_identity_threshold' => config('tontine.identity.required_for_withdrawal') ? (int) config('tontine.identity.withdrawal_threshold') : null,
]))->middleware('throttle:60,1,app-config');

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
    Route::post('wallet/deposits', [DepositController::class, 'store'])->middleware(['phone.verified', 'throttle:10,1,deposit-create']);
    Route::get('wallet/deposits/{deposit}', [DepositController::class, 'show'])->whereUuid('deposit')->middleware('throttle:60,1,deposit-show');

    // Carte d'épargne individuelle
    Route::get('cards', [CardController::class, 'index']);
    Route::post('cards', [CardController::class, 'store'])->middleware('throttle:20,1,card-create');
    Route::get('cards/{card}', [CardController::class, 'show'])->whereUuid('card');
    Route::post('cards/{card}/pay', [CardController::class, 'pay'])->whereUuid('card')->middleware('throttle:60,1,card-pay');
    Route::post('cards/{card}/withdraw', [CardController::class, 'withdraw'])->whereUuid('card')->middleware('throttle:10,1,card-withdraw');

    // Vérification du numéro (SMS)
    Route::post('otp/request', [OtpController::class, 'request'])->middleware('throttle:5,10,otp-request');
    Route::post('otp/verify', [OtpController::class, 'verify'])->middleware('throttle:10,10,otp-verify');

    // Vérification d'identité
    Route::post('identity/signature', [IdentityController::class, 'signature'])->middleware('throttle:10,1,identity-sign');
    Route::post('identity', [IdentityController::class, 'store'])->middleware('throttle:5,10,identity-submit');

    // Parrainage et support
    Route::get('referral', [ReferralController::class, 'show']);
    Route::get('support', [SupportController::class, 'index']);
    Route::get('support/unread', [SupportController::class, 'unread']);
    Route::post('support', [SupportController::class, 'store'])->middleware('throttle:20,1,support-send');

    // Retraits Mobile Money
    Route::get('withdrawals', [WithdrawalController::class, 'index']);
    Route::post('withdrawals', [WithdrawalController::class, 'store'])->middleware(['phone.verified', 'identity.verified', 'throttle:10,1,withdrawal-create']);
    Route::post('withdrawals/{withdrawal}/cancel', [WithdrawalController::class, 'cancel'])->whereUuid('withdrawal')->middleware('throttle:20,1,withdrawal-cancel');

    // Notifications push
    Route::post('devices', [DeviceController::class, 'store'])->middleware('throttle:20,1,device-register');
    Route::delete('devices', [DeviceController::class, 'destroy'])->middleware('throttle:20,1,device-remove');

    // Bulle collective
    Route::get('bubbles', [BubbleController::class, 'index']);
    Route::get('bubbles/discover', BubbleDiscoverController::class);
    Route::get('bubbles/{bubble}', [BubbleController::class, 'show'])->whereUuid('bubble');
    Route::post('bubbles/{bubble}/join', [BubbleController::class, 'join'])->whereUuid('bubble')->middleware('throttle:20,1,bubble-join');
    Route::post('bubbles/{bubble}/leave', [BubbleController::class, 'leave'])->whereUuid('bubble')->middleware('throttle:20,1,bubble-leave');
    Route::post('bubbles/{bubble}/cycles/{cycle}/pay', [BubbleController::class, 'payCycle'])->whereUuid('bubble')->whereNumber('cycle')->middleware('throttle:60,1,bubble-pay');

    // Administration (rôle admin requis en plus du jeton)
    Route::middleware('admin')->prefix('admin')->group(function () {
        // Double authentification : accessible même avant l'inscription (sinon on ne pourrait jamais s'inscrire)
        Route::get('mfa', [AdminMfaController::class, 'status']);
        Route::post('mfa/setup', [AdminMfaController::class, 'setup'])->middleware('throttle:10,1,mfa-setup');
        Route::post('mfa/enable', [AdminMfaController::class, 'enable'])->middleware('throttle:10,1,mfa-enable');
        Route::post('mfa/disable', [AdminMfaController::class, 'disable'])->middleware('throttle:5,1,mfa-disable');
    });

    Route::middleware(['admin', 'admin.mfa'])->prefix('admin')->group(function () {
        Route::get('settings', [AdminSettingsController::class, 'index']);
        Route::put('settings', [AdminSettingsController::class, 'update']);
        Route::get('identity', [AdminIdentityController::class, 'index']);
        Route::post('identity/{identity}/approve', [AdminIdentityController::class, 'approve'])->whereUuid('identity');
        Route::post('identity/{identity}/reject', [AdminIdentityController::class, 'reject'])->whereUuid('identity');
        Route::get('support', [AdminSupportController::class, 'index']);
        Route::get('support/unread', [AdminSupportController::class, 'unread']);
        Route::get('support/{user}', [AdminSupportController::class, 'show'])->whereUuid('user');
        Route::post('support/{user}', [AdminSupportController::class, 'reply'])->whereUuid('user')->middleware('throttle:60,1,admin-support-reply');
        Route::get('stats', [AdminStatsController::class, 'show']);
        Route::get('insights', [AdminInsightsController::class, 'show']);
        Route::get('audit', [AdminStatsController::class, 'audit']);
        Route::get('users', [AdminUserController::class, 'index']);
        Route::post('users/{user}/ban', [AdminUserController::class, 'ban'])->whereUuid('user');
        Route::post('users/{user}/unban', [AdminUserController::class, 'unban'])->whereUuid('user');
        Route::get('cards', [AdminCardController::class, 'index']);
        Route::get('cards/{card}', [AdminCardController::class, 'show'])->whereUuid('card');
        Route::get('deposits', [AdminDepositController::class, 'index']);
        Route::get('withdrawals', [AdminWithdrawalController::class, 'index']);
        Route::post('withdrawals/{withdrawal}/approve', [AdminWithdrawalController::class, 'approve'])->whereUuid('withdrawal');
        Route::post('withdrawals/{withdrawal}/paid', [AdminWithdrawalController::class, 'paid'])->whereUuid('withdrawal');
        Route::post('withdrawals/{withdrawal}/reject', [AdminWithdrawalController::class, 'reject'])->whereUuid('withdrawal');
        Route::get('bubbles', [AdminBubbleController::class, 'index']);
        Route::post('bubbles', [AdminBubbleController::class, 'store'])->middleware('throttle:30,1,admin-bubble-create');
        Route::post('bubbles/{bubble}/start', [AdminBubbleController::class, 'start'])->whereUuid('bubble');
        Route::post('bubbles/{bubble}/cancel', [AdminBubbleController::class, 'cancel'])->whereUuid('bubble');
        Route::post('bubbles/{bubble}/cycles/{cycle}/close', [AdminBubbleController::class, 'closeCycle'])->whereUuid('bubble')->whereNumber('cycle');
    });
});
