<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_punch_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('zk_user_id');
            $table->dateTime('record_time');
            $table->unsignedTinyInteger('state')->nullable();
            $table->string('source', 20)->default('realtime');
            $table->timestamps();

            $table->unique(['zk_user_id', 'record_time']);
            $table->index(['record_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_punch_logs');
    }
};
