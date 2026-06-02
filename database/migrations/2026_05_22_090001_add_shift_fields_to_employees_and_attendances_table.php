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
        Schema::table('employees', function (Blueprint $table) {
            $table->time('office_start_time')->nullable()->after('joining_date');
            $table->time('office_end_time')->nullable()->after('office_start_time');
            $table->unsignedSmallInteger('late_grace_minutes')->default(0)->after('office_end_time');
            $table->unsignedSmallInteger('early_grace_minutes')->default(0)->after('late_grace_minutes');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->boolean('is_early_departure')->default(false)->after('late_minutes');
            $table->unsignedSmallInteger('early_departure_minutes')->default(0)->after('is_early_departure');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['is_early_departure', 'early_departure_minutes']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'office_start_time',
                'office_end_time',
                'late_grace_minutes',
                'early_grace_minutes',
            ]);
        });
    }
};
