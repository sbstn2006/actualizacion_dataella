<?php

namespace App\Services\Otp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class InalambriaSmsAdapter
{
    public function __construct(
        private readonly InalambriaTokenProvider $tokenProvider,
    ) {}

    public function send(string $phoneNumber, string $messageText): InalambriaSmsResult
    {
        if (preg_match('/\A573\d{9}\z/', $phoneNumber) !== 1) {
            throw new InvalidArgumentException('The mobile number must use the Colombian international format.');
        }

        if (trim($messageText) === '') {
            throw new InvalidArgumentException('The SMS message cannot be empty.');
        }

        $token = $this->tokenProvider->accessToken();
        $baseUrl = config('services.inalambria.base_url');
        $connectTimeout = config('services.inalambria.connect_timeout');
        $timeout = config('services.inalambria.timeout');

        if (
            ! is_string($baseUrl)
            || ! is_int($connectTimeout)
            || $connectTimeout < 1
            || ! is_int($timeout)
            || $timeout < 1
        ) {
            Log::warning('inalambria.sms.request_failed', [
                'http_status' => null,
                'failure_type' => 'configuration',
            ]);

            throw new InalambriaRequestException('Inalambria integration configuration is incomplete.');
        }

        $requestStartedAt = hrtime(true);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($token)
                ->withoutRedirecting()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post(rtrim($baseUrl, '/').'/mtmessage', [
                    'Type' => 1,
                    'Devices' => $phoneNumber,
                    'MessageText' => $messageText,
                ]);
        } catch (ConnectionException) {
            $this->logRequestFailure('connection', null, $requestStartedAt);

            throw new InalambriaRequestException('Inalambria SMS request failed.', requestMayHaveBeenAccepted: true);
        } catch (Throwable) {
            $this->logRequestFailure('unexpected', null, $requestStartedAt);

            throw new InalambriaRequestException('Inalambria SMS request failed.', requestMayHaveBeenAccepted: true);
        }

        if (! $response->successful()) {
            $this->logRequestFailure('http_error', $response->status(), $requestStartedAt);

            if ($response->status() === 401) {
                try {
                    $this->tokenProvider->invalidate($token);
                } catch (Throwable) {
                    Log::warning('inalambria.token.invalidation_failed', [
                        'failure_type' => 'cache',
                    ]);
                }
            }

            throw new InalambriaRequestException('Inalambria SMS request failed.', requestMayHaveBeenAccepted: true);
        }

        $data = $response->json();

        if (! is_array($data) || array_is_list($data)) {
            $this->logRequestFailure('invalid_response', $response->status(), $requestStartedAt);

            throw new InalambriaRequestException('Inalambria SMS response was invalid.', requestMayHaveBeenAccepted: true);
        }

        Log::info('inalambria.sms.response', [
            'http_status' => $response->status(),
            'request_duration_ms' => $this->durationMilliseconds($requestStartedAt),
        ]);

        return new InalambriaSmsResult(
            httpStatus: $response->status(),
            providerStatus: $this->responseIdentifier($data['Status'] ?? null),
            transactionNumber: $this->responseIdentifier($data['TransactionNumber'] ?? null),
            customMessageId: $this->responseIdentifier($data['CustomMessageId'] ?? null),
        );
    }

    private function logRequestFailure(string $failureType, ?int $httpStatus, int $requestStartedAt): void
    {
        Log::warning('inalambria.sms.request_failed', [
            'http_status' => $httpStatus,
            'failure_type' => $failureType,
            'request_duration_ms' => $this->durationMilliseconds($requestStartedAt),
        ]);
    }

    private function durationMilliseconds(int $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1_000_000, 2);
    }

    private function responseIdentifier(mixed $value): string|int|null
    {
        return is_string($value) || is_int($value) ? $value : null;
    }
}
