<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Crée le compte administrateur à partir de ADMIN_PHONE et ADMIN_PASSWORD (12 caractères minimum).
 * Ne fait rien si l'une des deux manque ; n'affiche jamais le mot de passe ; ne l'écrase jamais s'il existe déjà.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $phone = Phone::normalize((string) env('ADMIN_PHONE'));
        $password = (string) env('ADMIN_PASSWORD');

        if ($phone === null || strlen($password) < 12) {
            $this->command?->warn('AdminSeeder ignoré : ADMIN_PHONE (numéro ivoirien) et ADMIN_PASSWORD (12 caractères minimum) sont requis.');

            return;
        }

        $admin = User::query()->where('phone', $phone)->first();

        if (! $admin) {
            $admin = new User;
            $admin->fill([
                'full_name' => 'Administrateur',
                'phone' => $phone,
                'password_hash' => $password,
                'referral_code' => strtoupper(Str::random(8)),
            ]);
        }

        $admin->role = 'admin';
        $admin->save();
    }
}
