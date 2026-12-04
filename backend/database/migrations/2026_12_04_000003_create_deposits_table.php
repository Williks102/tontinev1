<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('provider');                        // feexpay | paystack
            $table->string('network')->nullable();             // mtn_ci, orange_ci, moov_ci, wave_ci (FeexPay)
            $table->string('phone')->nullable();               // numéro qui paie (FeexPay)
            $table->unsignedBigInteger('amount');              // XOF
            $table->string('status')->default('pending');      // pending | succeeded | failed | review
            $table->string('provider_reference')->nullable()->unique();
            $table->text('payment_url')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestampTz('credited_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });

        DB::statement('ALTER TABLE deposits ADD CONSTRAINT deposits_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE deposits ADD CONSTRAINT deposits_status_valid CHECK (status IN ('pending', 'succeeded', 'failed', 'review'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('deposits');
    }
};
