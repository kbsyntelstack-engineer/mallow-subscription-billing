<?php

namespace App\Console\Commands;

use App\Jobs\AggregateMerchantUsage;
use App\Models\Merchant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

#[Signature('usage:aggregate
    {--from= : First day to recompute (Y-m-d); defaults to every day that can still receive events}
    {--now : Run immediately instead of on the queue}')]
#[Description('Roll raw usage events up into daily totals')]
class AggregateUsage extends Command
{
    public function handle(): int
    {
        $from = $this->option('from');

        if ($from !== null && ! CarbonImmutable::canBeCreatedFromFormat($from, 'Y-m-d')) {
            $this->error('--from must be a date like 2026-01-31.');

            return self::INVALID;
        }

        if ($this->option('now')) {
            Queue::setDefaultDriver('sync');
        }

        Merchant::query()->eachById(function (Merchant $merchant) use ($from) {
            $oldest = now()->subHours($merchant->late_arrival_hours + 1);

            AggregateMerchantUsage::dispatch(
                $merchant->id,
                $from ?? $merchant->dayOf($oldest)->toDateString(),
                // Tomorrow is included for events stamped slightly ahead around midnight.
                $merchant->today()->addDays(2)->toDateString(),
            );
        });

        $this->info($this->option('now') ? 'Usage aggregated.' : 'Aggregation queued.');

        return self::SUCCESS;
    }
}
