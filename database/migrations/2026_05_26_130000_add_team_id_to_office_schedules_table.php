<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('office_schedules', function (Blueprint $table) {
            $table->dropUnique(['day_of_week']);
            $table->foreignId('team_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            // 0 = company default; otherwise matches team_id
            $table->unsignedBigInteger('scope_key')->default(0)->after('team_id');
            $table->unique(['scope_key', 'day_of_week']);
        });

        DB::table('office_schedules')->update([
            'scope_key' => 0,
            'team_id' => null,
        ]);
    }

    public function down(): void
    {
        Schema::table('office_schedules', function (Blueprint $table) {
            $table->dropUnique(['scope_key', 'day_of_week']);
            $table->dropConstrainedForeignId('team_id');
            $table->dropColumn('scope_key');
            $table->unique('day_of_week');
        });
    }
};
