<?php

namespace App\Services\Otp;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class InalambriaTokenProvider
{
    private const int TOKEN_EXPIRY_MARGIN_SECONDS = 60;

    private const int LOCK_LEASE_SECONDS = 20;

    private const int LOCK_WAIT_SECONDS = 10;

    public function accessToken(): string
    {
        $configuration = $this->configuration();
        $cacheKey = $this->cacheKey($configuration);

        if (($token = $this->cachedToken($cacheKey)) !== null) {
            return $token;
        }

        return Cache::lock($cacheKey.':lock', self::LOCK_LEASE_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($cacheKey, $configuration): string {
                if (($token = $this->cachedToken($cacheKey)) !== null) {
                    return $token;
                }

                return $this->requestToken($cacheKey, $configuration);
            });
    }

    public function invalidate(string $token): void
    {
        $configuration = $this->configuration();
        $cacheKey = $this->cacheKey($configuration);

        Cache::lock($cacheKey.':lock', self::LOCK_LEASE_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($cacheKey, $token): void {
                $cachedToken = $this->cachedToken($cacheKey);

                if ($cachedToken !== null && hash_equals($cachedToken, $token)) {
                    Cache::forget($cacheKey);

                    Log::notice('inalambria.token.invalidated', [
                        'reason' => 'provider_rejected',
                    ]);
                }
            });
    }

    /**
     * @param  array{base_url: string, username: string, password: string, connect_timeout: int, timeout: int}  $configuration
     */
    private function cacheKey(array $configuration): string
    {
        return 'inalambria:access-token:'.hash(
            'sha256',
            $configuration['base_url']."\0".$configuration['username']."\0".$configuration['password'],
        );
    }

    /**
     * @return array{base_url: string, username: string, password: string, connect_timeout: int, timeout: int}
     */
    private function configuration(): array
    {
        $baseUrl = config('services.inalambria.base_url');
        $username = config('services.inalambria.username');
        $password = config('services.inalambria.password');
        $connectTimeout = config('services.inalambria.connect_timeout');
        $timeout = config('services.inalambria.timeout');
        $urlParts = is_string($baseUrl) ? parse_url($baseUrl) : false;

        if (
            ! is_string($baseUrl)
            || filter_var($baseUrl, FILTER_VALIDATE_URL) === false
            || ! is_array($urlParts)
            || ($urlParts['scheme'] ?? null) !== 'https'
            || ! isset($urlParts['host'])
            || isset($urlParts['user'])
            || isset($urlParts['pass'])
            || isset($urlParts['query'])
            || isset($urlParts['fragment'])
            || ! in_array($urlParts['path'] ?? '', ['', '/'], true)
            || ! is_string($username)
            || $username === ''
            || ! is_string($password)
            || $password === ''
            || ! is_int($connectTimeout)
            || $connectTimeout < 1
            || ! is_int($timeout)
            || $timeout < 1
        ) {
            Log::warning('inalambria.token.request_failed', [
                'http_status' => null,
                'failure_type' => 'configuration',
            ]);

            throw new InalambriaRequestException('Inalambria integration configuration is incomplete.');
        }

        return [
            'base_url' => rtrim($baseUrl, '/'),
            'username' => $username,
            'password' => $password,
            'connect_timeout' => $connectTimeout,
            'timeout' => $timeout,
        ];
    }

    private function cachedToken(string $cacheKey): ?string
    {
        $encryptedToken = Cache::get($cacheKey);

        if (! is_string($encryptedToken)) {
            return null;
        }

        try {
            return Crypt::decryptString($encryptedToken);
        } catch (DecryptException) {
            Cache::forget($cacheKey);

            Log::warning('inalambria.token.cache_invalid', [
                'failure_type' => 'cache_invalid',
            ]);

            return null;
        }
    }

    /**
     * @param  array{base_url: string, username: string, password: string, connect_timeout: int, timeout: int}  $configuration
     */
    private function requestToken(string $cacheKey, array $configuration): string
    {
        $requestStartedAt = hrtime(true);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth($configuration['username'], $configuration['password'])
                ->withoutRedirecting()
                ->connectTimeout($configuration['connect_timeout'])
                ->timeout($configuration['timeout'])
                ->post($configuration['base_url'].'/token', [
                    'grant_type' => 'password',
                ]);
        } catch (ConnectionException) {
            $this->logRequestFailure('connection', null, $requestStartedAt);

            throw new InalambriaRequestException('Inalambria token request failed.');
        } catch (Throwable) {
            $this->logRequestFailure('unexpected', null, $requestStartedAt);

            throw new InalambriaRequestException('Inalambria token request failed.');
        }

        if (! $response->successful()) {
            $this->logRequestFailure('http_error', $response->status(), $requestStartedAt);

            throw new InalambriaRequestException('Inalambria token request failed.');
        }

        $data = $response->json();
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;
        $expiresIn = is_array($data) ? ($data['expires_in'] ?? null) : null;

        if (
            ! is_string($token)
            || trim($token) === ''
            || (! is_int($expiresIn) && (! is_string($expiresIn) || ! ctype_digit($expiresIn)))
            || (int) $expiresIn <= self::TOKEN_EXPIRY_MARGIN_SECONDS
        ) {
            $this->logRequestFailure('invalid_response', $response->status(), $requestStartedAt);

            throw new InalambriaRequestException('Inalambria token response was invalid.');
        }

        Cache::put(
            $cacheKey,
            Crypt::encryptString($token),
            now()->addSeconds((int) $expiresIn - self::TOKEN_EXPIRY_MARGIN_SECONDS),
        );

        Log::info('inalambria.token.response', [
            'http_status' => $response->status(),
            'request_duration_ms' => $this->durationMilliseconds($requestStartedAt),
        ]);

        return $token;
    }

    private function logRequestFailure(string $failureType, ?int $httpStatus, int $requestStartedAt): void
    {
        Log::warning('inalambria.token.request_failed', [
            'http_status' => $httpStatus,
            'failure_type' => $failureType,
            'request_duration_ms' => $this->durationMilliseconds($requestStartedAt),
        ]);
    }

    private function durationMilliseconds(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1_000_000, 2);
    }
}
