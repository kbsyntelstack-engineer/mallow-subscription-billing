<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('currency', 3);
            // Decides which calendar day an event belongs to and when a cycle ends.
            $table->string('timezone', 64);
            // Commercial terms, adjustable per merchant. The defaults match App\Models\Merchant.
            $table->unsignedInteger('usage_rate_limit')->default(120);
            $table->unsignedInteger('api_rate_limit')->default(300);
            $table->unsignedSmallInteger('late_arrival_hours')->default(24);
            $table->timestamps();
        });

        Schema::create('merchant_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('prefix', 16);
            $table->char('key_hash', 64)->unique();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });

        // Kept apart from merchants so that numbering an invoice never locks the merchant row.
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->foreignId('merchant_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('merchant_api_keys');
        Schema::dropIfExists('merchants');
    }
};
