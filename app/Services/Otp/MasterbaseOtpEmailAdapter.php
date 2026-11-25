<?php

namespace App\Services\Otp;

use App\Exceptions\OtpDeliveryException;
use App\Mail\OtpCodeMail;
use App\Models\User;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class MasterbaseOtpEmailAdapter implements OtpEmailSender
{
    public function send(User $user, string $code): void
    {
        $adapterStartedAt = hrtime(true);

        try {
            $this->sendRequest($user, $code, $adapterStartedAt);
        } catch (OtpDeliveryException $exception) {
            throw $exception;
        } catch (Throwable) {
            Log::error('masterbase.otp_email.request_failed', [
                'http_status' => null,
                'accepted' => false,
                'failure_type' => 'unexpected',
                'adapter_duration_ms' => round((hrtime(true) - $adapterStartedAt) / 1_000_000, 2),
            ]);

            // This redacted event is the report; suppress Laravel's unredacted exception report.
            throw new class('OTP email delivery failed.') extends RuntimeException implements ShouldntReport {};
        }
    }

    private function sendRequest(User $user, string $code, int $adapterStartedAt): void
    {
        $baseUrl = config('services.masterbase.base_url');
        $client = config('services.masterbase.client');
        $username = config('services.masterbase.username');
        $password = config('services.masterbase.password');
        $fromName = config('services.masterbase.from_name');
        $fromEmail = config('services.masterbase.from_email');
        $timeout = config('services.masterbase.timeout');

        if (
            ! is_string($baseUrl)
            || filter_var($baseUrl, FILTER_VALIDATE_URL) === false
            || parse_url($baseUrl, PHP_URL_SCHEME) !== 'https'
            || parse_url($baseUrl, PHP_URL_HOST) !== 'api2023.masterbase.com'
            || rtrim((string) parse_url($baseUrl, PHP_URL_PATH), '/') !== '/UniqueMail/v3'
            || ! is_string($client)
            || preg_match('/\A[a-zA-Z0-9._-]+\z/', $client) !== 1
            || ! is_string($username)
            || $username === ''
            || ! is_string($password)
            || $password === ''
            || ! is_string($fromName)
            || $fromName === ''
            || ! is_string($fromEmail)
            || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false
            || ! is_int($timeout)
            || $timeout < 1
        ) {
            Log::warning('masterbase.otp_email.request_failed', [
                'http_status' => null,
                'accepted' => false,
                'failure_type' => 'configuration',
                'adapter_duration_ms' => round((hrtime(true) - $adapterStartedAt) / 1_000_000, 2),
            ]);

            throw new OtpDeliveryException('La configuración de correo no está completa.');
        }

        $endpoint = rtrim($baseUrl, '/').'/'.$client;
        $message = new OtpCodeMail($code);
        $payload = [
            'GeneralData' => [
                'FromName' => $fromName,
                'From' => $fromEmail,
                'To' => [
                    'Email' => [$user->email],
                ],
                'Message' => [
                    'Subject' => OtpCodeMail::SUBJECT,
                    'Classification' => 'T',
                    'Body' => [
                        'Format' => 'html',
                        'Value' => $message->render(),
                    ],
                ],
                'Options' => [
                    'OpenTracking' => 'true',
                    'ClickTracking' => 'true',
                    'TextHtmlTracking' => 'true',
                    'AutoTextBody' => 'false',
                ],
            ],
        ];

        $requestStartedAt = hrtime(true);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth($username, $password)
                ->connectTimeout(3)
                ->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('masterbase.otp_email.request_failed', [
                'http_status' => null,
                'accepted' => false,
                'failure_type' => 'connection',
                'request_duration_ms' => round((hrtime(true) - $requestStartedAt) / 1_000_000, 2),
            ]);

            throw new OtpDeliveryException(
                'No fue posible conectar con el servicio de correo.',
                previous: $exception,
            );
        }

        $requestDuration = round((hrtime(true) - $requestStartedAt) / 1_000_000, 2);
        $status = $response->json('Status');
        $accepted = $response->successful()
            && is_array($status)
            && ($status['Code'] ?? null) === '200'
            && ($status['Value'] ?? null) === 'OK';
        $logContext = [
            'http_status' => $response->status(),
            'accepted' => $accepted,
            'request_duration_ms' => $requestDuration,
        ];

        if (! $accepted) {
            Log::warning('masterbase.otp_email.response', [
                ...$logContext,
                'failure_type' => $response->successful() ? 'provider_rejected' : 'http_error',
            ]);

            throw new OtpDeliveryException('El proveedor no aceptó la solicitud de correo.');
        }

        Log::info('masterbase.otp_email.response', $logContext);
    }
}
