<?php

namespace App\Billing;

use App\Models\Merchant;
use Illuminate\Support\Facades\Validator;

/**
 * The terms agreed with a merchant. MerchantObserver clears the cached copy.
 * Set by us, never through the merchant's own API.
 */
final class MerchantSettings
{
    private const array RULES = [
        'usage_rate_limit' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        'api_rate_limit' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        'late_arrival_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
    ];

    public function __construct(private readonly BillingCache $cache) {}

    /** The merchant with its terms, from the cache. */
    public function merchant(int $merchantId): ?Merchant
    {
        $attributes = $this->cache->remember(
            BillingCache::merchant($merchantId),
            'merchant_ttl',
            fn () => Merchant::find($merchantId)?->getRawOriginal(),
        );

        return $attributes === null ? null : Merchant::hydrate([$attributes])->first();
    }

    /** @param array<string, mixed> $settings any of the keys of RULES */
    public function update(Merchant $merchant, array $settings): Merchant
    {
        $merchant->update(Validator::validate($settings, self::RULES));

        return $merchant;
    }
}
