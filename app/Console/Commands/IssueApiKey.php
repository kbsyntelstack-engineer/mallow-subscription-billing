<?php

namespace App\Console\Commands;

use App\Billing\ApiKeys;
use App\Models\Merchant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('merchant:issue-key {merchant : Merchant id} {name=default : What the key is for}')]
#[Description('Issue an API key for a merchant')]
class IssueApiKey extends Command
{
    public function handle(ApiKeys $keys): int
    {
        $merchant = Merchant::find($this->argument('merchant'));

        if ($merchant === null) {
            $this->error('Merchant not found.');

            return self::FAILURE;
        }

        $this->line($keys->issue($merchant, $this->argument('name')));
        $this->warn('Store this key now. It cannot be shown again.');

        return self::SUCCESS;
    }
}
