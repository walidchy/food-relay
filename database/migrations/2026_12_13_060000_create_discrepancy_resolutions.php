<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allocations', function (Blueprint $table) {
            $table->unsignedInteger('resolved_quantity')->default(0);
        });

        DB::table('allocations')->whereNotNull('resolved_at')->whereNotNull('received_quantity')
            ->update(['resolved_quantity' => DB::raw('quantity - received_quantity')]);

        Schema::create('discrepancy_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('allocation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('outcome', 16);
            $table->string('note', 500);
            $table->timestampTz('created_at');
            $table->unique(['allocation_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discrepancy_resolutions');
        Schema::table('allocations', function (Blueprint $table) {
            $table->dropColumn('resolved_quantity');
        });
    }
};
