<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bubbles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->unsignedBigInteger('pot_amount');              // cagnotte reçue par le preneur à chaque tour
            $table->unsignedSmallInteger('max_positions');         // positions = nombre de tours
            $table->unsignedBigInteger('contribution_amount');     // pot_amount / max_positions
            $table->unsignedBigInteger('fee_amount');              // commission par position et par tour
            $table->unsignedSmallInteger('commission_bps');        // taux utilisé à la création (1000 = 10 %)
            $table->string('period_unit');                         // days | month
            $table->unsignedSmallInteger('period_value');
            $table->unsignedSmallInteger('max_positions_per_member');
            $table->string('status')->default('filling');          // filling | ready | active | completed | cancelled
            $table->timestampTz('start_date')->nullable();
            $table->unsignedSmallInteger('current_cycle')->default(0);
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index('status');
        });

        DB::statement('ALTER TABLE bubbles ADD CONSTRAINT bubbles_pot_positive CHECK (pot_amount > 0)');
        DB::statement('ALTER TABLE bubbles ADD CONSTRAINT bubbles_positions_valid CHECK (max_positions BETWEEN 2 AND 100)');
        // La cagnotte se divise exactement entre les positions : aucun arrondi sur l'argent
        DB::statement('ALTER TABLE bubbles ADD CONSTRAINT bubbles_pot_divisible CHECK (contribution_amount * max_positions = pot_amount)');
        DB::statement("ALTER TABLE bubbles ADD CONSTRAINT bubbles_period_unit_valid CHECK (period_unit IN ('days', 'month'))");
        DB::statement('ALTER TABLE bubbles ADD CONSTRAINT bubbles_period_value_valid CHECK (period_value >= 1)');
        DB::statement("ALTER TABLE bubbles ADD CONSTRAINT bubbles_status_valid CHECK (status IN ('filling', 'ready', 'active', 'completed', 'cancelled'))");

        // Une ligne par position. Un membre à 2 positions a 2 lignes, donc 2 tours.
        Schema::create('bubble_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('bubble_id')->constrained('bubbles')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('slot_number');           // ordre d'arrivée, à partir de 1
            $table->boolean('has_received')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['bubble_id', 'slot_number']);
            $table->index('user_id');
        });

        Schema::create('bubble_cycles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('bubble_id')->constrained('bubbles')->restrictOnDelete();
            $table->unsignedSmallInteger('cycle_number');
            $table->foreignUuid('beneficiary_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('slot_id')->constrained('bubble_slots')->restrictOnDelete();
            $table->timestampTz('opens_at');
            $table->timestampTz('due_at');
            $table->unsignedBigInteger('collected')->default(0);   // cotisations (hors commission) encaissées pour ce tour
            $table->unsignedBigInteger('paid_out')->default(0);    // somme déjà versée au preneur
            $table->string('status')->default('pending');          // pending | paid | paid_partial
            $table->timestampTz('paid_out_at')->nullable();
            $table->timestampsTz();

            $table->unique(['bubble_id', 'cycle_number']);
            $table->index(['status', 'due_at']);
        });

        DB::statement("ALTER TABLE bubble_cycles ADD CONSTRAINT bubble_cycles_status_valid CHECK (status IN ('pending', 'paid', 'paid_partial'))");

        // Ce que chaque membre doit pour chaque tour (créé au go de l'admin)
        Schema::create('cycle_contributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cycle_id')->constrained('bubble_cycles')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('positions');
            $table->unsignedBigInteger('base_amount');             // cotisation × positions
            $table->unsignedBigInteger('fee_amount');              // commission × positions
            $table->string('status')->default('due');              // due | paid | paid_late
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();

            $table->unique(['cycle_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE cycle_contributions ADD CONSTRAINT cycle_contributions_status_valid CHECK (status IN ('due', 'paid', 'paid_late'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cycle_contributions');
        Schema::dropIfExists('bubble_cycles');
        Schema::dropIfExists('bubble_slots');
        Schema::dropIfExists('bubbles');
    }
};
