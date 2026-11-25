<?php

namespace App\Services\Auth;

use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FailoverStore;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use LogicException;

class AtomicRateLimiter
{
    private const int LOCK_LEASE_SECONDS = 30;

    private const int LOCK_WAIT_SECONDS = 2;

    private readonly RateLimiter $rateLimiter;

    public function __construct(
        private readonly Repository $cache,
        Application $application,
    ) {
        $store = $cache->getStore();

        if (
            ! ($store instanceof LockProvider)
            || $store instanceof NullStore
            || $store instanceof FailoverStore
            || ($store instanceof ArrayStore && ! $application->environment('testing'))
        ) {
            throw new LogicException('El almacén de caché no puede garantizar locks atómicos para autenticación.');
        }

        $this->rateLimiter = new RateLimiter($cache);
    }

    /**
     * @param  list<array{key: string, max_attempts: int, decay_seconds: int}>  $limits
     */
    public function consume(array $limits, string $message): void
    {
        if ($limits === []) {
            throw new LogicException('Se requiere al menos un límite de intentos.');
        }

        $normalizedLimits = array_map(fn (array $limit): array => [
            'key' => $limit['key'],
            'max_attempts' => max(1, $limit['max_attempts']),
            'decay_seconds' => max(1, $limit['decay_seconds']),
        ], $limits);

        $lockKeys = array_values(array_unique(array_column($normalizedLimits, 'key')));
        sort($lockKeys, SORT_STRING);

        try {
            $this->withLocks($lockKeys, 0, function () use ($normalizedLimits, $message): void {
                foreach ($normalizedLimits as $limit) {
                    if ($this->rateLimiter->tooManyAttempts($limit['key'], $limit['max_attempts'])) {
                        throw new ThrottleRequestsException(
                            $message,
                            headers: [
                                'Retry-After' => (string) max(1, $this->rateLimiter->availableIn($limit['key'])),
                            ],
                        );
                    }
                }

                foreach ($normalizedLimits as $limit) {
                    $this->rateLimiter->hit($limit['key'], $limit['decay_seconds']);
                }
            });
        } catch (LockTimeoutException $exception) {
            throw new ThrottleRequestsException(
                $message,
                $exception,
                ['Retry-After' => '1'],
            );
        }
    }

    public function clear(string $key, string $message): void
    {
        try {
            $this->withLocks([$key], 0, function () use ($key): void {
                $this->rateLimiter->clear($key);
            });
        } catch (LockTimeoutException $exception) {
            throw new ThrottleRequestsException(
                $message,
                $exception,
                ['Retry-After' => '1'],
            );
        }
    }

    /**
     * @param  list<string>  $keys
     */
    private function withLocks(array $keys, int $index, Closure $callback): mixed
    {
        if ($index >= count($keys)) {
            return $callback();
        }

        $lockName = 'auth:rate-limit-lock:'.hash('sha256', $keys[$index]);

        return $this->cache
            ->lock($lockName, self::LOCK_LEASE_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, fn (): mixed => $this->withLocks($keys, $index + 1, $callback));
    }
}
