<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Unique: whatever happens in the queue, a cycle is billed once.
            $table->foreignId('billing_cycle_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('number');
            $table->char('currency', 3);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('base_minor');
            $table->unsignedBigInteger('overage_minor');
            $table->unsignedBigInteger('total_minor');
            $table->dateTime('issued_at');
            $table->timestamps();

            $table->unique(['merchant_id', 'number']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_version_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->string('description');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('billed_days');
            $table->unsignedSmallInteger('cycle_days');
            $table->unsignedBigInteger('used_units')->nullable();
            $table->unsignedBigInteger('included_units')->nullable();
            $table->unsignedBigInteger('overage_units')->nullable();
            // The full-cycle base price, or the overage price per unit.
            $table->unsignedBigInteger('rate_micros');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
