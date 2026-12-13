<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allocations', function (Blueprint $table) {
            // Existing deliveries can still receive receipts without inventing a departure date.
            $table->boolean('dispatch_required')->default(false);
            $table->timestampTz('dispatched_at')->nullable();
            $table->string('dispatch_note', 500)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancellation_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('allocations', function (Blueprint $table) {
            $table->dropColumn(['dispatch_required', 'dispatched_at', 'dispatch_note', 'cancelled_at', 'cancellation_note']);
        });
    }
};
