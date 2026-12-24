<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $production = $this->app->environment('production');

        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $production);
        DB::prohibitDestructiveCommands($production);
        URL::forceHttps($production);

        $this->configureRateLimits();
    }

    private function configureRateLimits(): void
    {
        // Two separate budgets per API key; how large they are is agreed with the merchant.
        RateLimiter::for('usage', fn (Request $request) => Limit::perMinute($request->attributes->get('merchant')->usage_rate_limit)
            ->by('usage:'.$request->attributes->get('api_key_id')));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute($request->attributes->get('merchant')->api_rate_limit)
            ->by('api:'.$request->attributes->get('api_key_id')));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.mb_strtolower($request->string('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by('login-ip:'.$request->ip()),
        ]);
    }
}
