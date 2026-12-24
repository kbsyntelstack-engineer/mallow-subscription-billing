<?php

namespace App\Http\Middleware;

use App\Billing\ApiKeys;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant from the API key. Everything after it works on that
 * merchant only; no tenant id is ever taken from the request.
 */
class AuthenticateMerchant
{
    public function __construct(private readonly ApiKeys $keys) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $identity = $token ? $this->keys->authenticate($token) : null;

        if ($identity === null) {
            throw new AuthenticationException('Missing or invalid API key.');
        }

        $request->attributes->set('merchant', $identity['merchant']);
        $request->attributes->set('api_key_id', $identity['key_id']);

        return $next($request);
    }
}
