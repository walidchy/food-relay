<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('networks', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('kind', ['coordinator', 'donor', 'receiver']);
            $table->unique(['network_id', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->restrictOnDelete();
            $table->foreignId('donor_id')->constrained('organizations')->restrictOnDelete();
            $table->uuid('request_id');
            $table->unique(['donor_id', 'request_id']);
            $table->string('product', 120);
            $table->enum('unit', ['crates', 'kg', 'boxes', 'items']);
            $table->unsignedInteger('offered_quantity');
            $table->unsignedInteger('collected_quantity')->nullable();
            $table->string('pickup_address', 255);
            $table->date('pickup_date');
            $table->timestampTz('collected_at')->nullable();
            $table->timestampsTz();
            $table->index(['network_id', 'pickup_date']);
        });

        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_id')->constrained()->restrictOnDelete();
            $table->foreignId('receiver_id')->constrained('organizations')->restrictOnDelete();
            $table->uuid('request_id');
            $table->unique(['donation_id', 'request_id']);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('received_quantity')->nullable();
            $table->string('receipt_note', 500)->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->enum('resolution', ['returned', 'damaged', 'other'])->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('donation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('allocation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 40);
            $table->json('details');
            $table->timestampTz('created_at');
            $table->index(['donation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_events');
        Schema::dropIfExists('allocations');
        Schema::dropIfExists('donations');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('networks');
    }
};
