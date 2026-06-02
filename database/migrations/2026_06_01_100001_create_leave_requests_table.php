<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('leave_type', 32);
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason');
            $table->string('status', 32)->index();
            $table->foreignId('team_lead_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('team_lead_reviewed_at')->nullable();
            $table->text('team_lead_comment')->nullable();
            $table->foreignId('super_admin_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('super_admin_reviewed_at')->nullable();
            $table->text('super_admin_comment')->nullable();
            $table->string('rejected_by_stage', 32)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index(['team_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
