<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('billing_interval', 16);
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['merchant_id', 'name']);
        });

        // Prices are never updated in place: a change adds a version.
        Schema::create('plan_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('base_price_minor');
            $table->unsignedBigInteger('included_units');
            $table->unsignedBigInteger('overage_rate_micros');
            $table->dateTime('effective_at');
            $table->timestamps();

            $table->unique(['plan_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_versions');
        Schema::dropIfExists('plans');
    }
};
