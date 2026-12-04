<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Envois de webhook déjà traités (idempotence : les prestataires rejouent leurs envois)
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->string('provider');
            $table->string('delivery_id');
            $table->string('event', 40)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['provider', 'delivery_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
