<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('messaging_accounts', function (Blueprint $table) {
            $table->text('api_key')->nullable()->change();
            $table->string('unipile_account_id', 80)->nullable()->unique()->after('whatsapp_account_id');
            $table->string('whatsapp_number', 40)->nullable()->after('unipile_account_id');
            $table->string('whatsapp_status', 20)->nullable()->after('whatsapp_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messaging_accounts', function (Blueprint $table) {
            $table->dropUnique(['unipile_account_id']);
            $table->dropColumn(['unipile_account_id', 'whatsapp_number', 'whatsapp_status']);
        });
    }
};
