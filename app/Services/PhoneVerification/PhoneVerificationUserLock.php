<?php

namespace App\Services\PhoneVerification;

use Closure;
use Illuminate\Support\Facades\Cache;

class PhoneVerificationUserLock
{
    private const int LEASE_SECONDS = 180;

    private const int WAIT_SECONDS = 5;

    public function run(int|string $userId, Closure $callback, ?int $waitSeconds = null): mixed
    {
        $signature = hash_hmac('sha256', (string) $userId, (string) config('app.key'));

        return Cache::lock('phone-verification:user:'.$signature, self::LEASE_SECONDS)
            ->block($waitSeconds ?? self::WAIT_SECONDS, $callback);
    }
}
