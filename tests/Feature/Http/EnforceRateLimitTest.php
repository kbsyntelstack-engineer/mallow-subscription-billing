<?php

namespace Tests\Feature\Http;

use App\Http\Middleware\EnforceRateLimit;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class EnforceRateLimitTest extends TestCase
{
    public function test_requests_that_arrive_while_another_is_being_handled_count(): void
    {
        RateLimiter::for('test', fn () => Limit::perMinute(2)->by('key'));
        $second = $third = null;

        $first = $this->send(function () use (&$second, &$third) {
            $second = $this->send(function () use (&$third) {
                $third = $this->send();
            });
        });

        $this->assertSame([200, 200, 429], [$first, $second, $third]);
    }

    public function test_a_window_ends_after_its_time_and_the_next_one_starts_from_zero(): void
    {
        $this->freezeTime();
        RateLimiter::for('test', fn () => Limit::perMinute(2)->by('key'));

        $this->assertSame([200, 200, 429], [$this->send(), $this->send(), $this->send()]);
        $this->travel(59)->seconds();
        $this->assertSame(429, $this->send());
        $this->travel(2)->seconds();
        $this->assertSame([200, 200, 429], [$this->send(), $this->send(), $this->send()]);
    }

    public function test_a_request_refused_by_one_limit_does_not_use_up_another(): void
    {
        $limits = [Limit::perMinute(2)->by('shared'), Limit::perMinute(1)->by('narrow')];
        RateLimiter::for('test', function () use (&$limits) {
            return $limits;
        });

        $this->assertSame([200, 429, 429], [$this->send(), $this->send(), $this->send()]);

        $limits = [$limits[0]];
        $this->assertSame([200, 429], [$this->send(), $this->send()]);
    }

    private function send(?Closure $meanwhile = null): int
    {
        try {
            return app(EnforceRateLimit::class)->handle(Request::create('/'), function () use ($meanwhile) {
                $meanwhile && $meanwhile();

                return response('ok');
            }, 'test')->getStatusCode();
        } catch (ThrottleRequestsException $e) {
            $this->assertGreaterThan(0, $e->getHeaders()['Retry-After']);

            return $e->getStatusCode();
        }
    }
}
