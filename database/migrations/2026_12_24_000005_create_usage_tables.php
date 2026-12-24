<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only and write-heavy: exactly one secondary index besides the
        // idempotency key, and no foreign keys (see docs/ARCHITECTURE.md).
        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id');
            $table->unsignedBigInteger('customer_id');
            $key = $table->string('idempotency_key', 64);
            $table->unsignedInteger('units');
            $table->date('usage_date');
            $table->dateTime('occurred_at');
            $table->dateTime('created_at');

            // Keys are case-sensitive; the default MySQL collation is not.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $key->charset('ascii')->collation('ascii_bin');
            }

            $table->unique(['merchant_id', 'idempotency_key']);
            // Covers the aggregation query completely.
            $table->index(['customer_id', 'usage_date', 'units']);
        });

        // Derived from usage_events and rebuildable from it.
        Schema::create('daily_usages', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id');
            $table->date('usage_date');
            $table->unsignedBigInteger('merchant_id');
            $table->unsignedBigInteger('units');
            $table->unsignedInteger('events_count');
            $table->dateTime('aggregated_at');

            $table->primary(['customer_id', 'usage_date']);
            $table->index(['merchant_id', 'usage_date', 'customer_id', 'units'], 'daily_usages_dashboard_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_usages');
        Schema::dropIfExists('usage_events');
    }
};
