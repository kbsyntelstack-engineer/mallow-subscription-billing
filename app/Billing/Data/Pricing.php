<?php

namespace App\Billing\Data;

use App\Enums\BillingInterval;
use App\Models\PlanVersion;

/**
 * The pricing of one plan version. Serialised to an array for the cache,
 * because the application does not allow objects to be unserialised from it.
 */
final readonly class Pricing
{
    public function __construct(
        public int $planVersionId,
        public int $planId,
        public string $planName,
        public BillingInterval $interval,
        public int $basePriceMinor,
        public int $includedUnits,
        public int $overageRateMicros,
    ) {}

    public static function fromModel(PlanVersion $version): self
    {
        return new self(
            $version->id,
            $version->plan_id,
            $version->plan->name,
            $version->plan->billing_interval,
            $version->base_price_minor,
            $version->included_units,
            $version->overage_rate_micros,
        );
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(...[...$data, 'interval' => BillingInterval::from($data['interval'])]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [...get_object_vars($this), 'interval' => $this->interval->value];
    }
}
