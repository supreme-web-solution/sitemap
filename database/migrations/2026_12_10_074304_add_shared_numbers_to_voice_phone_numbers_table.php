<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A shared number belongs to the platform owner, not to one workspace, so it has no team.
        Schema::table('voice_phone_numbers', function (Blueprint $table) {
            $table->boolean('shared')->default(false)->after('status');
            // Calls one shared number may place a day. Null or 0 = no limit.
            $table->unsignedInteger('daily_call_limit')->nullable()->after('shared');
            $table->foreignId('team_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('voice_phone_numbers')->where('shared', true)->delete();

        Schema::table('voice_phone_numbers', function (Blueprint $table) {
            $table->dropColumn(['shared', 'daily_call_limit']);
            $table->foreignId('team_id')->nullable(false)->change();
        });
    }
};
