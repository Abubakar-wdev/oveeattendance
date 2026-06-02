<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'hr', 'employee'])->default('employee')->after('email');
            $table->foreignId('employee_id')->nullable()->after('role')->constrained('employees')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('employee_id');
            $table->unique('employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropUnique(['employee_id']);
            $table->dropColumn(['role', 'employee_id', 'is_active']);
        });
    }
};
