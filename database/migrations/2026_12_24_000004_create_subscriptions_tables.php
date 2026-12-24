<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // The plan the subscription renews on; past plans live on the segments.
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            // The instant the current cycle ends (UTC); null once cancelled.
            $table->dateTime('renews_at')->nullable();
            // Calculated by the database: customer_id while active, else null. A unique index
            // ignores nulls, so a customer has one active subscription and any number of old ones.
            $table->unsignedBigInteger('active_customer_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'active' THEN customer_id END")
                ->unique();
            $table->timestamps();

            $table->index(['status', 'renews_at']);
        });

        Schema::create('billing_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->string('billing_interval', 16);
            // The full calendar cycle: the denominator for proration.
            $table->date('cycle_start');
            $table->date('cycle_end');
            // The part of it that is billed. All ends are exclusive.
            $table->date('service_start');
            $table->date('service_end');
            $table->dateTime('ends_at');
            $table->string('status', 16);
            $table->timestamps();

            $table->unique(['subscription_id', 'service_start']);
            $table->index(['status', 'ends_at']);
            $table->index(['merchant_id', 'status', 'service_end']);
        });

        // One row per plan used within the cycle; together they cover it without gaps.
        Schema::create('billing_cycle_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_cycle_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_version_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();

            $table->unique(['billing_cycle_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_cycle_segments');
        Schema::dropIfExists('billing_cycles');
        Schema::dropIfExists('subscriptions');
    }
};
