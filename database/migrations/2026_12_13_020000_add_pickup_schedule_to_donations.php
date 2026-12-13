<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->date('scheduled_pickup_date')->nullable();
            $table->time('pickup_window_start')->nullable();
            $table->time('pickup_window_end')->nullable();
            $table->unsignedInteger('pickup_schedule_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn(['scheduled_pickup_date', 'pickup_window_start', 'pickup_window_end', 'pickup_schedule_version']);
        });
    }
};
