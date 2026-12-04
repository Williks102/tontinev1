<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\FeexPayService;
use App\Services\PaystackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DepositTest extends TestCase
{
    use RefreshDatabase;

    private const FX_SECRET = 'whsec_feexpay_test';

    private const PS_SECRET = 'sk_test_paystack';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'tontine.payment_providers' => ['feexpay', 'paystack'],
            'services.feexpay.api_key' => 'fp_test_key',
            'services.feexpay.shop_id' => 'shop_123',
            'services.feexpay.base_url' => 'https://api-v2.feexpay.me',
            'services.feexpay.webhook_secret' => self::FX_SECRET,
            'services.feexpay.webhook_secret_previous' => null,
            'services.paystack.secret_key' => self::PS_SECRET,
            'services.paystack.base_url' => 'https://api.paystack.co',
        ]);
        $this->user = User::factory()->create();
    }

    // ---------- Aides ----------

    private function fxCreate(int $amount = 10_000, array $extra = []): Deposit
    {
        Http::fake(['api-v2.feexpay.me/api/transactions/public/requesttopay/*' => Http::response(['reference' => 'fx-ref-'.Str::random(6), 'status' => 'PENDING'])]);

        $id = $this->actingAs($this->user)->postJson('/api/wallet/deposits', $extra + [
            'amount' => $amount, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '07 07 00 00 01',
        ])->assertCreated()->json('id');

        return Deposit::findOrFail($id);
    }

    private function fxStatus(string $reference, string $status, int $amount): void
    {
        Http::fake(["api-v2.feexpay.me/api/transactions/public/single/status/{$reference}" => Http::response(['status' => $status, 'amount' => $amount])]);
    }

    /** Webhook FeexPay signé comme FeexPay le ferait. */
    private function fxWebhook(string $reference, string $event = 'transaction.successful', array $opts = [])
    {
        $body = json_encode(['reference' => $reference, 'status' => 'SUCCESSFUL']);
        $timestamp = (string) ($opts['timestamp'] ?? time());
        $deliveryId = $opts['delivery'] ?? 'del-'.Str::random(8);
        $signature = $opts['signature'] ?? 'v1='.FeexPayService::signature($timestamp, $deliveryId, $body, $opts['secret'] ?? self::FX_SECRET);

        return $this->call('POST', '/api/webhooks/feexpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_FEEXPAY_SIGNATURE' => $signature,
            'HTTP_X_FEEXPAY_TIMESTAMP' => $timestamp,
            'HTTP_X_FEEXPAY_DELIVERY_ID' => $deliveryId,
            'HTTP_X_FEEXPAY_EVENT' => $event,
        ], $body);
    }

    private function psWebhook(string $reference, ?string $signature = null)
    {
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $reference, 'amount' => 1_000_000, 'currency' => 'XOF']]);

        return $this->call('POST', '/api/webhooks/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature ?? PaystackService::signature($body, self::PS_SECRET),
        ], $body);
    }

    private function balance(): int
    {
        return $this->user->fresh()->balance;
    }

    // ---------- Création d'une recharge ----------

    public function test_methods_lists_only_configured_providers_feexpay_first(): void
    {
        $this->actingAs($this->user)->getJson('/api/wallet/methods')
            ->assertOk()->assertJsonPath('providers', ['feexpay', 'paystack'])->assertJsonPath('min', 500);

        config(['services.paystack.secret_key' => null]);
        $this->actingAs($this->user)->getJson('/api/wallet/methods')->assertJsonPath('providers', ['feexpay']);
    }

    public function test_creating_a_deposit_does_not_credit_the_wallet(): void
    {
        $deposit = $this->fxCreate(10_000);

        $this->assertSame('pending', $deposit->status);
        $this->assertSame('+2250707000001', $deposit->phone);
        $this->assertSame(0, $this->balance());
        $this->assertSame(0, WalletTransaction::count());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/requesttopay/mtn_ci')
            && $r['amount'] === 10_000 && $r['phoneNumber'] === '+2250707000001');
    }

    public function test_deposit_amount_is_bounded(): void
    {
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 100, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '0707000001'])
            ->assertJsonValidationErrors('amount');
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 5_000_000, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '0707000001'])
            ->assertJsonValidationErrors('amount');
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 1000.5, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '0707000001'])
            ->assertJsonValidationErrors('amount');
        $this->assertSame(0, Deposit::count());
    }

    public function test_feexpay_deposit_requires_a_valid_network_and_phone(): void
    {
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 1000, 'provider' => 'feexpay'])
            ->assertJsonValidationErrors(['network', 'phone']);
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 1000, 'provider' => 'feexpay', 'network' => 'inconnu', 'phone' => '0707000001'])
            ->assertJsonValidationErrors('network');
    }

    public function test_an_unavailable_provider_is_refused(): void
    {
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 1000, 'provider' => 'bitcoin'])
            ->assertJsonValidationErrors('provider');
    }

    public function test_when_the_provider_is_down_the_deposit_is_marked_failed(): void
    {
        Http::fake(['api-v2.feexpay.me/*' => Http::response(['message' => 'down'], 500)]);

        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 1000, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '0707000001'])
            ->assertStatus(502);

        $this->assertSame('failed', Deposit::first()->status);
        $this->assertSame(0, $this->balance());
    }

    public function test_deposits_require_authentication(): void
    {
        $this->postJson('/api/wallet/deposits', ['amount' => 1000])->assertUnauthorized();
    }

    // ---------- Webhook FeexPay : le chemin normal ----------

    public function test_a_verified_successful_webhook_credits_the_wallet_exactly_once(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->fxWebhook($deposit->provider_reference)->assertOk();

        $this->assertSame(10_000, $this->balance());
        $this->assertSame('succeeded', $deposit->fresh()->status);
        $this->assertSame(1, WalletTransaction::where('type', 'deposit')->count());
    }

    public function test_a_replayed_delivery_does_not_credit_twice(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->fxWebhook($deposit->provider_reference, opts: ['delivery' => 'same-delivery'])->assertOk();
        $this->fxWebhook($deposit->provider_reference, opts: ['delivery' => 'same-delivery'])->assertOk()->assertJsonPath('duplicate', true);

        $this->assertSame(10_000, $this->balance());
    }

    public function test_a_new_delivery_for_an_already_credited_deposit_does_not_credit_again(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->fxWebhook($deposit->provider_reference)->assertOk();
        $this->fxWebhook($deposit->provider_reference)->assertOk();

        $this->assertSame(10_000, $this->balance());
        $this->assertSame(1, WalletTransaction::where('type', 'deposit')->count());
    }

    // ---------- Webhook FeexPay : les abus ----------

    public function test_a_webhook_with_a_wrong_signature_is_rejected_and_credits_nothing(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->fxWebhook($deposit->provider_reference, opts: ['secret' => 'secret-de-l-attaquant'])->assertUnauthorized();
        $this->fxWebhook($deposit->provider_reference, opts: ['signature' => 'v1=deadbeef'])->assertUnauthorized();

        $this->assertSame(0, $this->balance());
    }

    public function test_a_webhook_without_signature_headers_is_rejected(): void
    {
        $deposit = $this->fxCreate(10_000);

        $this->postJson('/api/webhooks/feexpay', ['reference' => $deposit->provider_reference])->assertUnauthorized();

        $this->assertSame(0, $this->balance());
    }

    public function test_a_stale_webhook_is_rejected_even_with_a_valid_signature(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->fxWebhook($deposit->provider_reference, opts: ['timestamp' => time() - 3_600])->assertUnauthorized();

        $this->assertSame(0, $this->balance());
    }

    public function test_the_previous_webhook_secret_is_still_accepted_during_rotation(): void
    {
        config(['services.feexpay.webhook_secret_previous' => 'ancien-secret']);
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->fxWebhook($deposit->provider_reference, opts: ['secret' => 'ancien-secret'])->assertOk();

        $this->assertSame(10_000, $this->balance());
    }

    public function test_a_signed_webhook_claiming_success_is_not_believed_if_the_provider_says_pending(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'PENDING', 10_000);

        $this->fxWebhook($deposit->provider_reference)->assertOk();

        $this->assertSame(0, $this->balance());
        $this->assertSame('pending', $deposit->fresh()->status);
    }

    public function test_a_different_paid_amount_is_never_credited_automatically(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 500);

        $this->fxWebhook($deposit->provider_reference)->assertOk();

        $this->assertSame(0, $this->balance());
        $this->assertSame('review', $deposit->fresh()->status);
    }

    public function test_a_webhook_for_an_unknown_reference_changes_nothing(): void
    {
        $this->fxWebhook('reference-inconnue')->assertOk();

        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_when_the_provider_cannot_be_reached_the_webhook_is_retried_later(): void
    {
        $deposit = $this->fxCreate(10_000);
        // Première lecture du statut en erreur, la suivante réussit (un second Http::fake n'écraserait pas le premier)
        Http::fake(['api-v2.feexpay.me/api/transactions/public/single/status/*' => Http::sequence()
            ->pushStatus(500)
            ->push(['status' => 'SUCCESSFUL', 'amount' => 10_000])]);

        $this->fxWebhook($deposit->provider_reference, opts: ['delivery' => 'retry-me'])->assertStatus(503);
        $this->assertSame(0, $this->balance());

        // Le prestataire rejoue le même envoi, cette fois la lecture du statut fonctionne
        $this->fxWebhook($deposit->provider_reference, opts: ['delivery' => 'retry-me'])->assertOk();

        $this->assertSame(10_000, $this->balance());
    }

    public function test_a_failed_payment_marks_the_deposit_failed_without_credit(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'FAILED', 10_000);

        $this->fxWebhook($deposit->provider_reference, 'transaction.failed')->assertOk();

        $this->assertSame('failed', $deposit->fresh()->status);
        $this->assertSame(0, $this->balance());
    }

    // ---------- Suivi par l'utilisateur ----------

    public function test_polling_a_pending_deposit_credits_it_when_the_provider_confirms(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);

        $this->actingAs($this->user)->getJson("/api/wallet/deposits/{$deposit->id}")
            ->assertOk()->assertJsonPath('status', 'succeeded');

        $this->assertSame(10_000, $this->balance());
    }

    public function test_a_user_cannot_see_another_users_deposit(): void
    {
        $deposit = $this->fxCreate(10_000);
        $other = User::factory()->create();

        $this->actingAs($other)->getJson("/api/wallet/deposits/{$deposit->id}")->assertNotFound();
    }

    public function test_the_wallet_shows_the_balance_and_the_ledger(): void
    {
        $deposit = $this->fxCreate(10_000);
        $this->fxStatus($deposit->provider_reference, 'SUCCESSFUL', 10_000);
        $this->fxWebhook($deposit->provider_reference)->assertOk();

        $this->actingAs($this->user->fresh())->getJson('/api/wallet')
            ->assertOk()
            ->assertJsonPath('balance', 10_000)
            ->assertJsonPath('transactions.data.0.type', 'deposit')
            ->assertJsonPath('transactions.data.0.amount', 10_000)
            ->assertJsonPath('transactions.data.0.balance_after', 10_000);
    }

    // ---------- Paystack ----------

    public function test_paystack_deposit_returns_a_payment_url_and_is_credited_after_a_verified_webhook(): void
    {
        $this->user->forceFill(['email' => null])->save(); // sans e-mail : Paystack reçoit une adresse neutre
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => [
                'authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'abc', 'reference' => 'tp-ref-1',
            ]]),
        ]);

        $id = $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 10_000, 'provider' => 'paystack'])
            ->assertCreated()->assertJsonPath('payment_url', 'https://checkout.paystack.com/abc')->json('id');

        // Montant envoyé en sous-unité (× 100) et adresse e-mail neutre fabriquée
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/transaction/initialize')
            && $r['amount'] === 1_000_000 && str_ends_with($r['email'], '@'.config('tontine.placeholder_email_domain')));
        $this->assertSame(0, $this->balance());

        Http::fake(['api.paystack.co/transaction/verify/tp-ref-1' => Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 1_000_000]])]);
        $this->psWebhook('tp-ref-1')->assertOk();
        $this->psWebhook('tp-ref-1')->assertOk(); // rejeu

        $this->assertSame(10_000, $this->balance());
        $this->assertSame('succeeded', Deposit::findOrFail($id)->status);
    }

    public function test_a_paystack_webhook_with_a_wrong_signature_is_rejected(): void
    {
        $this->psWebhook('tp-ref-1', 'signature-forgee')->assertUnauthorized();
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_paystack_amount_mismatch_is_not_credited(): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => [
                'authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'abc', 'reference' => 'tp-ref-2',
            ]]),
        ]);
        $this->actingAs($this->user)->postJson('/api/wallet/deposits', ['amount' => 10_000, 'provider' => 'paystack'])->assertCreated();

        Http::fake(['api.paystack.co/transaction/verify/tp-ref-2' => Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 50_000]])]);
        $this->psWebhook('tp-ref-2')->assertOk();

        $this->assertSame(0, $this->balance());
        $this->assertSame('review', Deposit::first()->status);
    }
}
