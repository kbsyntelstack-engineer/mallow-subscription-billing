<?php

namespace App\Console\Commands;

use App\Billing\CycleInvoicer;
use App\Enums\SubscriptionStatus;
use App\Jobs\InvoiceBillingCyclesChunk;
use App\Jobs\RenewSubscriptionsChunk;
use App\Models\Subscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

#[Signature('billing:run {--now : Run immediately instead of on the queue}')]
#[Description('Renew subscriptions whose cycle has ended and invoice the cycles that are due')]
class RunBilling extends Command
{
    public function handle(CycleInvoicer $invoicer): int
    {
        if ($this->option('now')) {
            Queue::setDefaultDriver('sync');
        }

        $renewals = $this->dispatchChunks(
            Subscription::where('status', SubscriptionStatus::Active)->where('renews_at', '<=', now()),
            RenewSubscriptionsChunk::class,
        );
        $invoices = $this->dispatchChunks($invoicer->dueCycles(), InvoiceBillingCyclesChunk::class);

        $verb = $this->option('now') ? 'processed' : 'queued';
        $this->info("Renewals {$verb}: {$renewals}. Invoices {$verb}: {$invoices}.");

        return self::SUCCESS;
    }

    /**
     * @param  Builder<*>  $query
     * @param  class-string  $job
     */
    private function dispatchChunks(Builder $query, string $job): int
    {
        $count = 0;

        $query->select('id')->chunkById((int) config('billing.invoicing.cycles_per_job'), function (Collection $rows) use ($job, &$count) {
            $job::dispatch($rows->pluck('id')->all());
            $count += $rows->count();
        });

        return $count;
    }
}
