<?php

namespace App\Billing;

use App\Billing\Data\DateRange;
use App\Enums\BillingCycleStatus;
use App\Enums\InvoiceLineType;
use App\Models\BillingCycle;
use App\Models\BillingCycleSegment;
use App\Models\Invoice;
use App\Models\Merchant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Turns a finished billing cycle into an invoice, exactly once.
 */
final class CycleInvoicer
{
    public function __construct(
        private readonly UsageAggregator $aggregator,
        private readonly PlanCatalog $plans,
        private readonly ChargeCalculator $calculator,
    ) {}

    /**
     * Cycles that are over and can no longer receive late events. How long that
     * takes differs per merchant, but only a few distinct values are in use.
     *
     * @return Builder<BillingCycle>
     */
    public function dueCycles(): Builder
    {
        return BillingCycle::query()
            ->where('status', BillingCycleStatus::Open)
            ->where('ends_at', '<=', now())
            ->where(function (Builder $query) {
                foreach (Merchant::distinct()->pluck('late_arrival_hours') as $hours) {
                    $query->orWhere(fn (Builder $q) => $q
                        ->where('ends_at', '<=', $this->endedBefore($hours))
                        ->whereIn('merchant_id', Merchant::where('late_arrival_hours', $hours)->select('id')));
                }
            });
    }

    public function invoice(int $cycleId): Invoice
    {
        $cycle = BillingCycle::with('merchant')->findOrFail($cycleId);

        if ($cycle->status === BillingCycleStatus::Invoiced) {
            return $cycle->invoice()->firstOrFail();
        }

        if ($cycle->ends_at->greaterThan($this->endedBefore($cycle->merchant->late_arrival_hours))) {
            throw new LogicException("Billing cycle {$cycleId} may still receive usage.");
        }

        // Bill from the events themselves, not from whatever the last scheduled
        // aggregation happened to see.
        $this->aggregator->aggregate(
            $cycle->merchant_id,
            [$cycle->customer_id],
            new DateRange($cycle->service_start, $cycle->service_end),
        );

        return DB::transaction(function () use ($cycleId) {
            $cycle = BillingCycle::with('merchant')->lockForUpdate()->findOrFail($cycleId);

            // Another worker may have been faster.
            if ($cycle->status === BillingCycleStatus::Invoiced) {
                return $cycle->invoice()->firstOrFail();
            }

            return $this->createInvoice($cycle);
        }, attempts: 3);
    }

    private function createInvoice(BillingCycle $cycle): Invoice
    {
        $cycleDays = $cycle->cycleDays();
        $base = $overage = 0;
        $lines = [];

        foreach ($cycle->segments()->get() as $segment) {
            $pricing = $this->plans->version($segment->plan_version_id);
            $charge = $this->calculator->charge($pricing, $segment->days(), $cycleDays, $this->usedUnits($cycle, $segment));

            $common = [
                'plan_version_id' => $segment->plan_version_id,
                'starts_on' => $segment->starts_on,
                'ends_on' => $segment->ends_on,
                'billed_days' => $segment->days(),
                'cycle_days' => $cycleDays,
            ];

            $lines[] = [
                ...$common,
                'type' => InvoiceLineType::Base,
                'description' => "{$pricing->planName} plan",
                'rate_micros' => $pricing->basePriceMinor * 10_000,
                'amount_minor' => $charge->baseMinor,
            ];

            // Present even without overage, so the invoice shows usage against allowance.
            $lines[] = [
                ...$common,
                'type' => InvoiceLineType::Usage,
                'description' => "{$pricing->planName} usage",
                'used_units' => $charge->usedUnits,
                'included_units' => $charge->includedUnits,
                'overage_units' => $charge->overageUnits,
                'rate_micros' => $pricing->overageRateMicros,
                'amount_minor' => $charge->overageMinor,
            ];

            $base += $charge->baseMinor;
            $overage += $charge->overageMinor;
        }

        $invoice = Invoice::create([
            'merchant_id' => $cycle->merchant_id,
            'customer_id' => $cycle->customer_id,
            'billing_cycle_id' => $cycle->id,
            'number' => $this->nextNumber($cycle->merchant),
            'currency' => $cycle->merchant->currency,
            'period_start' => $cycle->service_start,
            'period_end' => $cycle->service_end,
            'base_minor' => $base,
            'overage_minor' => $overage,
            'total_minor' => $base + $overage,
            'issued_at' => now(),
        ]);

        $invoice->lines()->createMany($lines);
        $cycle->update(['status' => BillingCycleStatus::Invoiced]);

        return $invoice;
    }

    private function usedUnits(BillingCycle $cycle, BillingCycleSegment $segment): int
    {
        return (int) DB::table('daily_usages')
            ->where('customer_id', $cycle->customer_id)
            ->where('usage_date', '>=', $segment->starts_on->toDateString())
            ->where('usage_date', '<', $segment->ends_on->toDateString())
            ->sum('units');
    }

    /** Gapless per merchant: the number is rolled back together with a failed invoice. */
    private function nextNumber(Merchant $merchant): int
    {
        DB::table('invoice_sequences')->insertOrIgnore(['merchant_id' => $merchant->id, 'last_number' => 0]);
        DB::table('invoice_sequences')->where('merchant_id', $merchant->id)->increment('last_number');

        return (int) DB::table('invoice_sequences')->where('merchant_id', $merchant->id)->value('last_number');
    }

    private function endedBefore(int $lateArrivalHours): CarbonImmutable
    {
        return CarbonImmutable::now()
            ->subHours($lateArrivalHours)
            ->subMinutes((int) config('billing.invoicing.safety_margin_minutes'));
    }
}
