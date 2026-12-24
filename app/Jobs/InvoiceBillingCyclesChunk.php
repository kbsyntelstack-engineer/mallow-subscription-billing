<?php

namespace App\Jobs;

use App\Billing\CycleInvoicer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Retrying is harmless: cycles that already have an invoice are left alone.
 */
class InvoiceBillingCyclesChunk implements ShouldQueue
{
    use ProcessesIds, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /** @param list<int> $cycleIds */
    public function __construct(public readonly array $cycleIds) {}

    public function handle(CycleInvoicer $service): void
    {
        $this->processEach($this->cycleIds, $service->invoice(...));
    }
}
