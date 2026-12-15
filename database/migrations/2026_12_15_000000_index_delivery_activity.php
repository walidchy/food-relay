<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donation_events', function (Blueprint $table) {
            $table->index(['allocation_id', 'action', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('donation_events', function (Blueprint $table) {
            $table->dropIndex(['allocation_id', 'action', 'id']);
        });
    }
};
