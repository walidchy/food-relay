<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->unsignedInteger('unallocated_accounted')->default(0);
            $table->unsignedInteger('collection_version')->default(0);
            $table->string('collection_correction_note', 500)->nullable();
        });
        Schema::table('allocations', function (Blueprint $table) {
            $table->unsignedInteger('receipt_version')->default(0);
            $table->string('receipt_correction_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('allocations', function (Blueprint $table) {
            $table->dropColumn(['receipt_version', 'receipt_correction_note']);
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn(['unallocated_accounted', 'collection_version', 'collection_correction_note']);
        });
    }
};
