<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record, for each calling number, whether the person agreed to be called by the AI assistant.
     */
    public function up(): void
    {
        Schema::table('voice_contacts', function (Blueprint $table) {
            $table->string('consent_status', 20)->default('none')->after('do_not_call');
            $table->string('consent_basis', 40)->nullable()->after('consent_status');
            $table->text('consent_evidence')->nullable()->after('consent_basis');
            $table->timestamp('consent_recorded_at')->nullable()->after('consent_evidence');
            $table->foreignId('consent_recorded_by')->nullable()->after('consent_recorded_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('voice_contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consent_recorded_by');
            $table->dropColumn(['consent_status', 'consent_basis', 'consent_evidence', 'consent_recorded_at']);
        });
    }
};
