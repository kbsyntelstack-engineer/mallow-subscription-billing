<?php

namespace App\Billing\Data;

final readonly class RecordedUsage
{
    /** @param array{id: int, customer_id: int, units: int, usage_date: string, occurred_at: string} $event */
    public function __construct(
        public array $event,
        public bool $replayed,
    ) {}
}
