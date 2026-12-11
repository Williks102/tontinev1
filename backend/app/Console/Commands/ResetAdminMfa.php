<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Console\Command;

class ResetAdminMfa extends Command
{
    protected $signature = 'admin:reset-mfa {phone}';

    protected $description = 'Désactive la double authentification d\'un administrateur (téléphone perdu). À lancer depuis le shell Render.';

    public function handle(): int
    {
        $phone = Phone::normalize($this->argument('phone')) ?? $this->argument('phone');
        $user = User::query()->where('phone', $phone)->where('role', 'admin')->first();
        if (! $user) {
            $this->error('Aucun administrateur avec ce numéro.');

            return self::FAILURE;
        }

        $user->forceFill(['totp_secret' => null, 'totp_enabled_at' => null, 'totp_last_step' => null])->save();
        $user->tokens()->delete();
        $this->info('Double authentification désactivée ; les sessions de ce compte sont fermées.');

        return self::SUCCESS;
    }
}
