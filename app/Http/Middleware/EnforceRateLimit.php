<?php

namespace App\Http\Middleware;

use Closure;
use Exception;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;

/**
 * Laravel's throttle reads the counter before adding to it, and can overwrite it
 * while a new window starts, so parallel requests exceed the limit. Here each
 * window has a counter of its own that is only ever increased atomically, and
 * the count that returns decides.
 */
class EnforceRateLimit extends ThrottleRequests
{
    protected function handleRequest($request, Closure $next, array $limits)
    {
        // Look first, so a request refused by one limit does not use up another.
        foreach ($limits as $limit) {
            $resetsAt = $this->cache()->get($this->windowKey($limit->key));

            if ($resetsAt !== null && (int) $this->cache()->get($this->counterKey($limit->key, $resetsAt)) >= $limit->maxAttempts) {
                throw $this->refusal($request, $limit, $resetsAt);
            }
        }

        $remaining = [];

        foreach ($limits as $i => $limit) {
            [$count, $resetsAt] = $this->count($limit->key, $limit->decaySeconds);

            if ($count > $limit->maxAttempts) {
                throw $this->refusal($request, $limit, $resetsAt);
            }

            $remaining[$i] = $limit->maxAttempts - $count;
        }

        $response = $next($request);

        foreach ($limits as $i => $limit) {
            $this->addHeaders($response, $limit->maxAttempts, $remaining[$i]);
        }

        return $response;
    }

    /** @return array{int, int} this request's number in the window, and when the window ends */
    private function count(string $key, int $seconds): array
    {
        $resetsAt = now()->getTimestamp() + $seconds;

        // Only the first request opens the window; the others join it.
        if (! $this->cache()->add($this->windowKey($key), $resetsAt, $seconds)) {
            $resetsAt = (int) $this->cache()->get($this->windowKey($key), $resetsAt);
        }

        // The counter outlives its window, so it cannot expire while in use.
        $counter = $this->counterKey($key, $resetsAt);
        $this->cache()->add($counter, 0, $seconds * 2);

        return [(int) $this->cache()->increment($counter), $resetsAt];
    }

    private function refusal($request, object $limit, int|string $resetsAt): Exception
    {
        $retryAfter = max(1, (int) $resetsAt - now()->getTimestamp());
        $headers = $this->getHeaders($limit->maxAttempts, 0, $retryAfter);

        return is_callable($limit->responseCallback)
            ? new HttpResponseException(($limit->responseCallback)($request, $headers))
            : new ThrottleRequestsException('Too Many Attempts.', null, $headers);
    }

    private function windowKey(string $key): string
    {
        return "rate-limit:{$key}:window";
    }

    private function counterKey(string $key, int|string $resetsAt): string
    {
        return "rate-limit:{$key}:{$resetsAt}";
    }

    private function cache(): Repository
    {
        return Cache::store(config('cache.limiter'));
    }
}
