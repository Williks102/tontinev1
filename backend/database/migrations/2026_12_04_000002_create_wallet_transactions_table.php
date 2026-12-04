<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // restrictOnDelete : on ne perd jamais l'historique de l'argent d'un utilisateur
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type');                                  // deposit, withdrawal, card_payment, ...
            $table->bigInteger('amount');                            // signé : + crédit, - débit (XOF)
            $table->unsignedBigInteger('balance_after');
            // Clé d'idempotence : une même référence ne s'applique qu'une fois
            $table->string('reference')->nullable()->unique();
            $table->string('description');
            $table->jsonb('meta')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_amount_non_zero CHECK (amount <> 0)');

        // Journal immuable : aucune ligne ne peut être modifiée ni supprimée, même par erreur de code.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION wallet_transactions_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'wallet_transactions est un journal en ajout seul (modification interdite)';
            END;
            $$ LANGUAGE plpgsql;
        SQL);
        DB::unprepared('CREATE TRIGGER wallet_transactions_no_update BEFORE UPDATE OR DELETE ON wallet_transactions FOR EACH ROW EXECUTE FUNCTION wallet_transactions_append_only()');
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        DB::unprepared('DROP FUNCTION IF EXISTS wallet_transactions_append_only()');
    }
};
