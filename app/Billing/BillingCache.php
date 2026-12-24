<?php

namespace App\Billing;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Every cache key of the billing domain.
 *
 * Only arrays and scalars are cached (config/cache.php forbids objects).
 */
final class BillingCache
{
    /**
     * @param  Closure(): (array<mixed>|null)  $resolve  null is not cached
     * @return array<mixed>|null
     */
    public function remember(string $key, string $ttl, Closure $resolve): ?array
    {
        return Cache::remember($key, (int) config("billing.cache.{$ttl}"), $resolve);
    }

    public function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            Cache::forget($key);
        }
    }

    public static function plan(int $planId): string
    {
        return "billing:plan:{$planId}:current";
    }

    public static function planVersion(int $versionId): string
    {
        return "billing:plan-version:{$versionId}";
    }

    public static function merchant(int $merchantId): string
    {
        return "billing:merchant:{$merchantId}:settings";
    }

    public static function customer(int $merchantId, int $customerId): string
    {
        return "billing:merchant:{$merchantId}:customer:{$customerId}";
    }

    public static function dashboard(int $merchantId): string
    {
        return "billing:merchant:{$merchantId}:dashboard";
    }

    public static function apiKey(string $hash): string
    {
        return "billing:api-key:{$hash}";
    }
}
