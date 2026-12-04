<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paramètres modifiables par l'administrateur (barème de parrainage…)
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->jsonb('value');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('referrer_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('referee_id')->unique()->constrained('users')->restrictOnDelete(); // un filleul n'a qu'un parrain
            $table->unsignedBigInteger('referrer_bonus')->default(0);   // figés au moment du versement
            $table->unsignedBigInteger('referee_bonus')->default(0);
            $table->string('status')->default('pending');               // pending | rewarded | skipped
            $table->timestampTz('rewarded_at')->nullable();
            $table->timestampsTz();

            $table->index(['referrer_id', 'status']);
        });
        DB::statement('ALTER TABLE referrals ADD CONSTRAINT referrals_no_self CHECK (referrer_id <> referee_id)');
        DB::statement("ALTER TABLE referrals ADD CONSTRAINT referrals_status_valid CHECK (status IN ('pending', 'rewarded', 'skipped'))");

        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('phone_verified_at')->nullable();
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('code_hash', 64);                    // jamais le code en clair
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('document_id', 200);                 // identifiant Cloudinary privé (pièce)
            $table->string('selfie_id', 200);                   // identifiant Cloudinary privé (selfie)
            $table->string('status')->default('pending');       // pending | approved | rejected
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });
        DB::statement("ALTER TABLE identity_verifications ADD CONSTRAINT identity_status_valid CHECK (status IN ('pending', 'approved', 'rejected'))");
        // Une seule demande en attente par utilisateur, garantie par la base
        DB::statement("CREATE UNIQUE INDEX identity_one_pending ON identity_verifications (user_id) WHERE status = 'pending'");

        Schema::create('support_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();   // propriétaire de la conversation
            $table->foreignUuid('sender_id')->constrained('users')->restrictOnDelete();
            $table->boolean('is_admin')->default(false);
            $table->text('content');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('identity_verifications');
        Schema::dropIfExists('otp_codes');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('phone_verified_at'));
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('settings');
    }
};
