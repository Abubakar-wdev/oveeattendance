<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->foreignId('team_id')->nullable()->after('name')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->after('team_id')->constrained()->cascadeOnDelete();
            $table->index(['date', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
            $table->dropConstrainedForeignId('team_id');
            $table->unique('date');
        });
    }
};
