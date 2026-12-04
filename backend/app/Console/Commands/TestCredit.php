<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\WalletService;
use App\Support\Phone;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Crédite le portefeuille d'un compte de TEST pour essayer l'application sans paiement réel.
 * Refuse de s'exécuter en production : l'argent n'entre que par un paiement confirmé.
 */
class TestCredit extends Command
{
    protected $signature = 'tontine:test-credit {phone : Numéro du compte} {amount : Montant en FCFA}';

    protected $description = "Crédite un compte de test (interdit en production)";

    public function handle(WalletService $wallet): int
    {
        if (app()->isProduction()) {
            $this->error('Commande interdite en production : le portefeuille ne se crédite que par un paiement confirmé.');

            return self::FAILURE;
        }

        $phone = Phone::normalize($this->argument('phone'));
        $amount = (int) $this->argument('amount');
        $user = $phone ? User::query()->where('phone', $phone)->first() : null;

        if (! $user) {
            $this->error('Compte introuvable.');

            return self::FAILURE;
        }
        if ($amount <= 0) {
            $this->error('Le montant doit être un entier strictement positif.');

            return self::FAILURE;
        }

        $tx = $wallet->credit($user->id, $amount, 'test_credit', 'Crédit de test', 'test:'.Str::uuid());
        $this->info("Solde de {$user->full_name} : {$tx->balance_after} FCFA");

        return self::SUCCESS;
    }
}
