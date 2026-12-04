<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 60);
            $table->unsignedBigInteger('daily_amount');          // cotisation par case (XOF)
            $table->unsignedSmallInteger('total_days');          // nombre de cases
            $table->string('status')->default('active');         // active | completed
            // Renseignés au retrait : la commission retenue et la somme versée
            $table->unsignedBigInteger('commission_amount')->nullable();
            $table->unsignedBigInteger('payout_amount')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'status']);
        });

        DB::statement('ALTER TABLE savings_cards ADD CONSTRAINT savings_cards_daily_amount_positive CHECK (daily_amount > 0)');
        DB::statement('ALTER TABLE savings_cards ADD CONSTRAINT savings_cards_total_days_valid CHECK (total_days BETWEEN 2 AND 366)');
        DB::statement("ALTER TABLE savings_cards ADD CONSTRAINT savings_cards_status_valid CHECK (status IN ('active', 'completed'))");

        Schema::create('card_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('card_id')->constrained('savings_cards')->restrictOnDelete();
            $table->unsignedSmallInteger('day_index');           // case cochée, de 0 à total_days - 1
            $table->unsignedBigInteger('amount');
            $table->timestampTz('created_at')->useCurrent();

            // Une case ne se coche qu'une fois, même en cas de requêtes simultanées
            $table->unique(['card_id', 'day_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_payments');
        Schema::dropIfExists('savings_cards');
    }
};
