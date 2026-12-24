<?php

namespace App\Http\Middleware;

use App\Billing\MerchantSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The web counterpart of AuthenticateMerchant: the tenant is the signed-in user's. */
class ResolveUserMerchant
{
    public function __construct(private readonly MerchantSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $merchantId = $request->user()->merchant_id;
        $merchant = $merchantId === null ? null : $this->settings->merchant($merchantId);

        abort_if($merchant === null, 403, 'This user does not belong to a merchant.');

        $request->attributes->set('merchant', $merchant);

        return $next($request);
    }
}
