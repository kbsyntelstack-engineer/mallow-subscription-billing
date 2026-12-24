<?php

namespace App\Console\Commands;

use App\Billing\MerchantSettings;
use App\Models\Merchant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('merchant:configure
    {merchant : Merchant id}
    {--usage-rate-limit= : Usage requests per minute per API key}
    {--api-rate-limit= : Other API requests per minute per API key}
    {--late-arrival-hours= : How late a usage event may arrive (1 to 168)}')]
#[Description('Show or change the terms agreed with a merchant')]
class ConfigureMerchant extends Command
{
    public function handle(MerchantSettings $settings): int
    {
        $merchant = Merchant::find($this->argument('merchant'));

        if ($merchant === null) {
            $this->error('Merchant not found.');

            return self::FAILURE;
        }

        $changes = array_filter([
            'usage_rate_limit' => $this->option('usage-rate-limit'),
            'api_rate_limit' => $this->option('api-rate-limit'),
            'late_arrival_hours' => $this->option('late-arrival-hours'),
        ], fn (?string $value) => $value !== null);

        try {
            $settings->update($merchant, $changes);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }

        $this->table(['Setting', $merchant->name], [
            ['Usage requests per minute per key', $merchant->usage_rate_limit],
            ['Other API requests per minute per key', $merchant->api_rate_limit],
            ['Usage may arrive late by (hours)', $merchant->late_arrival_hours],
        ]);

        return self::SUCCESS;
    }
}
