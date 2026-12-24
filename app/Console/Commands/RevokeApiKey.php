<?php

namespace App\Console\Commands;

use App\Billing\ApiKeys;
use App\Models\MerchantApiKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('merchant:revoke-key {prefix : The first 10 characters of the key}')]
#[Description('Revoke an API key immediately')]
class RevokeApiKey extends Command
{
    public function handle(ApiKeys $keys): int
    {
        $matches = MerchantApiKey::where('prefix', $this->argument('prefix'))->whereNull('revoked_at')->get();

        if ($matches->isEmpty()) {
            $this->error('No active key has this prefix.');

            return self::FAILURE;
        }

        $matches->each($keys->revoke(...));
        $this->info('Revoked.');

        return self::SUCCESS;
    }
}
