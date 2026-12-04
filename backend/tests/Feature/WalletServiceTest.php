<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wallet = app(WalletService::class);
    }

    public function test_credit_and_debit_update_the_balance_and_the_ledger(): void
    {
        $user = User::factory()->create();

        $this->wallet->credit($user->id, 10_000, 'deposit', 'Recharge');
        $tx = $this->wallet->debit($user->id, 2_500, 'card_payment', 'Cotisation');

        $this->assertSame(7_500, $user->fresh()->balance);
        $this->assertSame(-2_500, $tx->amount);
        $this->assertSame(7_500, $tx->balance_after);
        $this->assertSame(2, WalletTransaction::where('user_id', $user->id)->count());
    }

    public function test_a_debit_beyond_the_balance_is_refused_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $this->wallet->credit($user->id, 1_000, 'deposit', 'Recharge');

        try {
            $this->wallet->debit($user->id, 1_001, 'card_payment', 'Cotisation');
            $this->fail('Le débit aurait dû être refusé.');
        } catch (InsufficientFundsException) {
        }

        $this->assertSame(1_000, $user->fresh()->balance);
        $this->assertSame(1, WalletTransaction::where('user_id', $user->id)->count());
    }

    public function test_the_same_reference_is_applied_only_once(): void
    {
        $user = User::factory()->create();

        $first = $this->wallet->credit($user->id, 5_000, 'deposit', 'Recharge', 'ref-1');
        $second = $this->wallet->credit($user->id, 5_000, 'deposit', 'Recharge', 'ref-1');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(5_000, $user->fresh()->balance);
    }

    public function test_amounts_must_be_strictly_positive(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->wallet->credit($user->id, 0, 'deposit', 'Recharge');
    }

    public function test_negative_amounts_cannot_be_used_to_move_money_the_wrong_way(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->wallet->debit($user->id, -1_000, 'card_payment', 'Cotisation'); // un débit négatif créditerait
    }

    public function test_the_ledger_cannot_be_modified_or_deleted(): void
    {
        $user = User::factory()->create();
        $tx = $this->wallet->credit($user->id, 5_000, 'deposit', 'Recharge');

        $caught = 0;
        foreach ([
            fn () => DB::table('wallet_transactions')->where('id', $tx->id)->update(['amount' => 999999]),
            fn () => DB::table('wallet_transactions')->where('id', $tx->id)->delete(),
        ] as $attempt) {
            DB::beginTransaction(); // le trigger lève une erreur : on isole chaque tentative
            try {
                $attempt();
            } catch (QueryException) {
                $caught++;
            }
            DB::rollBack();
        }

        $this->assertSame(2, $caught);
        $this->assertSame(5_000, (int) DB::table('wallet_transactions')->where('id', $tx->id)->value('amount'));
    }

    public function test_the_ledger_balance_always_matches_the_user_balance(): void
    {
        $user = User::factory()->create();
        $this->wallet->credit($user->id, 20_000, 'deposit', 'a');
        $this->wallet->debit($user->id, 3_300, 'card_payment', 'b');
        $this->wallet->credit($user->id, 1_000, 'refund', 'c');

        $this->assertSame($user->fresh()->balance, (int) WalletTransaction::where('user_id', $user->id)->sum('amount'));
    }
}
