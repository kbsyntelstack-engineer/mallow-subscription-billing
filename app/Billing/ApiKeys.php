<?php

namespace App\Billing;

use App\Models\Merchant;
use App\Models\MerchantApiKey;
use Illuminate\Support\Str;

/**
 * Merchant API keys. Only a SHA-256 hash is stored; a fast hash is appropriate
 * because the keys are long random strings, unlike passwords.
 */
final class ApiKeys
{
    public function __construct(
        private readonly BillingCache $cache,
        private readonly MerchantSettings $settings,
    ) {}

    /** @return string the plain key, which cannot be shown again */
    public function issue(Merchant $merchant, string $name): string
    {
        return $this->store($merchant, $name, 'mk_'.Str::random(48));
    }

    public function store(Merchant $merchant, string $name, string $plain): string
    {
        $merchant->apiKeys()->create([
            'name' => $name,
            'prefix' => substr($plain, 0, 10),
            'key_hash' => $this->hash($plain),
        ]);

        return $plain;
    }

    public function revoke(MerchantApiKey $key): void
    {
        $key->update(['revoked_at' => $key->revoked_at ?? now()]);

        $this->cache->forget(BillingCache::apiKey($key->key_hash));
    }

    /** @return array{key_id: int, merchant: Merchant}|null */
    public function authenticate(string $plain): ?array
    {
        $hash = $this->hash($plain);

        $entry = $this->cache->remember(BillingCache::apiKey($hash), 'api_key_ttl', function () use ($hash) {
            $key = MerchantApiKey::where('key_hash', $hash)->whereNull('revoked_at')->first();

            if ($key === null) {
                return null;
            }

            // Only on a cache miss, i.e. at most once per TTL and not on every request.
            $key->update(['last_used_at' => now()]);

            return ['key_id' => $key->id, 'merchant_id' => $key->merchant_id];
        });

        $merchant = $entry === null ? null : $this->settings->merchant($entry['merchant_id']);

        return $merchant === null ? null : ['key_id' => $entry['key_id'], 'merchant' => $merchant];
    }

    private function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
