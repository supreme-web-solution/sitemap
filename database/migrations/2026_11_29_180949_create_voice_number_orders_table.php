<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Numbers waiting on the carrier's identity check, before they exist as phone numbers.
     */
    public function up(): void
    {
        Schema::create('voice_number_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('country', 2);
            $table->string('number_type', 20);
            // Stamped on the number by the carrier, which is how it finds its way back to this workspace.
            $table->string('intent_id', 100)->unique();
            $table->text('verification_url');
            $table->timestamp('expires_at')->nullable();
            $table->string('status', 30)->default('awaiting_documents');
            $table->string('zernio_number_id', 100)->nullable();
            $table->string('e164', 32)->nullable();
            $table->text('id_check_url')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voice_number_orders');
    }
};
