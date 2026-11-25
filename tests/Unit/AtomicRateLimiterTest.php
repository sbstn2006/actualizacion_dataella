<?php

namespace Tests\Unit;

use App\Services\Auth\AtomicRateLimiter;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Application as LaravelApplication;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use LogicException;
use PHPUnit\Framework\TestCase;

class AtomicRateLimiterTest extends TestCase
{
    public function test_a_rejected_limit_releases_its_lock(): void
    {
        $limiter = $this->limiter();
        $limit = [
            'key' => 'auth:login:'.hash('sha256', 'test-login'),
            'max_attempts' => 1,
            'decay_seconds' => 60,
        ];

        $limiter->consume([$limit], 'Wait before trying again.');

        $firstRejection = $this->captureThrottle(
            fn () => $limiter->consume([$limit], 'Wait before trying again.'),
        );
        $secondRejection = $this->captureThrottle(
            fn () => $limiter->consume([$limit], 'Wait before trying again.'),
        );

        $this->assertGreaterThan(1, (int) $firstRejection->getHeaders()['Retry-After']);
        $this->assertGreaterThan(1, (int) $secondRejection->getHeaders()['Retry-After']);
    }

    public function test_rejected_compound_limit_does_not_increment_other_keys(): void
    {
        $limiter = $this->limiter();
        $exhausted = [
            'key' => 'auth:otp:'.hash('sha256', 'exhausted'),
            'max_attempts' => 1,
            'decay_seconds' => 60,
        ];
        $untouched = [
            'key' => 'auth:otp:'.hash('sha256', 'untouched'),
            'max_attempts' => 2,
            'decay_seconds' => 60,
        ];

        $limiter->consume([$exhausted], 'Wait before trying again.');
        $rejection = $this->captureThrottle(
            fn () => $limiter->consume([$untouched, $exhausted], 'Wait before trying again.'),
        );
        $this->assertSame(429, $rejection->getStatusCode());

        $limiter->consume([$untouched], 'Wait before trying again.');
        $limiter->consume([$untouched], 'Wait before trying again.');
        $this->captureThrottle(
            fn () => $limiter->consume([$untouched], 'Wait before trying again.'),
        );
    }

    public function test_array_cache_is_rejected_outside_testing(): void
    {
        $application = new LaravelApplication;
        $application->instance('env', 'local');

        $this->expectException(LogicException::class);

        new AtomicRateLimiter(new Repository(new ArrayStore), $application);
    }

    public function test_null_cache_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        new AtomicRateLimiter(new Repository(new NullStore), $this->testing_application());
    }

    private function limiter(): AtomicRateLimiter
    {
        return new AtomicRateLimiter(
            new Repository(new ArrayStore),
            $this->testing_application(),
        );
    }

    private function testing_application(): Application
    {
        $application = new LaravelApplication;
        $application->instance('env', 'testing');

        return $application;
    }

    private function captureThrottle(callable $callback): ThrottleRequestsException
    {
        try {
            $callback();
        } catch (ThrottleRequestsException $exception) {
            return $exception;
        }

        $this->fail('Se esperaba una respuesta limitada HTTP 429.');
    }
}
