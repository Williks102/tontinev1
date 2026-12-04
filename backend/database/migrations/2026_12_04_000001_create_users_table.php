<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('full_name');
            $table->string('phone')->unique();
            $table->string('email')->nullable()->unique();
            $table->string('password_hash');
            $table->string('role')->default('user');           // user | admin
            // Solde du portefeuille en XOF (entier, jamais négatif).
            $table->unsignedBigInteger('balance')->default(0);
            $table->string('referral_code')->unique();
            $table->uuid('referred_by')->nullable()->index();
            $table->boolean('is_banned')->default(false);
            $table->string('identity_status')->default('none'); // none | pending | verified | rejected
            $table->timestampsTz();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('referred_by')->references('id')->on('users')->nullOnDelete();
        });

        // Garde-fou en base : un solde ne peut jamais être négatif.
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_balance_non_negative CHECK (balance >= 0)');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_valid CHECK (role IN ('user', 'admin'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
