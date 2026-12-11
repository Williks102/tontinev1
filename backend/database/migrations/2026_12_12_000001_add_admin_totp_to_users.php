<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('totp_secret')->nullable();              // chiffré (cast « encrypted »)
            $table->timestampTz('totp_enabled_at')->nullable();   // nul tant que l'administrateur n'a pas confirmé un code
            $table->bigInteger('totp_last_step')->nullable();     // dernier pas de 30 s accepté : un code ne sert qu'une fois
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['totp_secret', 'totp_enabled_at', 'totp_last_step']);
        });
    }
};
