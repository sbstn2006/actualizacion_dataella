<?php

namespace Tests\Feature\Services\Otp;

use App\Services\Otp\InalambriaRequestException;
use App\Services\Otp\InalambriaSmsAdapter;
use App\Services\Otp\InalambriaTokenProvider;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

class InalambriaSmsAdapterTest extends TestCase
{
    public function test_sms_uses_existing_message_and_keeps_provider_identifiers_distinct(): void
    {
        $endpoints = $this->configureInalambria();
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            $endpoints['token_url'] => Http::response([
                'access_token' => 'private-bearer-token',
                'expires_in' => 14400,
            ]),
            $endpoints['sms_url'] => Http::response([
                'Status' => 'queued',
                'TransactionNumber' => 'transaction-123',
                'CustomMessageId' => 'custom-456',
                'MessageText' => 'private provider response',
            ]),
        ]);

        $result = $this->app->make(InalambriaSmsAdapter::class)
            ->send('573001234567', 'Tu código de verificación es 123456.');

        $this->assertSame(200, $result->httpStatus);
        $this->assertSame('queued', $result->providerStatus);
        $this->assertSame('transaction-123', $result->transactionNumber);
        $this->assertSame('custom-456', $result->customMessageId);
        $this->assertNotSame($result->transactionNumber, $result->customMessageId);

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === $endpoints['sms_url']
            && $request->data() === [
                'Type' => 1,
                'Devices' => '573001234567',
                'MessageText' => 'Tu código de verificación es 123456.',
            ]
            && $request->hasHeader('Authorization', 'Bearer private-bearer-token'));
    }

    public function test_invalid_colombian_mobile_number_is_rejected_before_any_http_request(): void
    {
        $this->configureInalambria();
        Http::preventStrayRequests();

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(InalambriaSmsAdapter::class)
            ->send('3001234567', 'Tu código de verificación es 123456.');
    }

    public function test_http_failure_does_not_log_phone_message_credentials_token_or_response_body(): void
    {
        $endpoints = $this->configureInalambria();
        Cache::flush();
        $handler = $this->useInstrumentationLogHandler();
        Http::preventStrayRequests();
        Http::fake([
            $endpoints['token_url'] => Http::response([
                'access_token' => 'private-bearer-token',
                'expires_in' => 14400,
            ]),
            $endpoints['sms_url'] => Http::response([
                'error' => 'private provider response private-bearer-token test-password',
            ], 503),
        ]);

        try {
            $this->app->make(InalambriaSmsAdapter::class)
                ->send('573001234567', 'Tu código de verificación es 123456.');
            $this->fail('An unsuccessful HTTP response must not return an SMS result.');
        } catch (InalambriaRequestException) {
            $failure = collect($handler->getRecords())->first(
                fn (LogRecord $record): bool => $record->message === 'inalambria.sms.request_failed',
            );
            $this->assertNotNull($failure);
            $this->assertSame(503, $failure->context['http_status'] ?? null);
            $this->assertSame('http_error', $failure->context['failure_type'] ?? null);
            $this->assertIsFloat($failure->context['request_duration_ms'] ?? null);
        }

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('573001234567', $logOutput);
        $this->assertStringNotContainsString('123456', $logOutput);
        $this->assertStringNotContainsString('test-user', $logOutput);
        $this->assertStringNotContainsString('test-password', $logOutput);
        $this->assertStringNotContainsString('private-bearer-token', $logOutput);
        $this->assertStringNotContainsString('private provider response', $logOutput);
    }

    public function test_connection_failure_does_not_log_phone_message_token_or_exception_message(): void
    {
        $endpoints = $this->configureInalambria();
        Cache::flush();
        $handler = $this->useInstrumentationLogHandler();
        Http::preventStrayRequests();
        Http::fake([
            $endpoints['token_url'] => Http::response([
                'access_token' => 'private-bearer-token',
                'expires_in' => 14400,
            ]),
            $endpoints['sms_url'] => Http::failedConnection('private connection failure 573001234567 123456'),
        ]);

        try {
            $this->app->make(InalambriaSmsAdapter::class)
                ->send('573001234567', 'Tu código de verificación es 123456.');
            $this->fail('A failed SMS connection must not return an SMS result.');
        } catch (InalambriaRequestException) {
            $failure = collect($handler->getRecords())->first(
                fn (LogRecord $record): bool => $record->message === 'inalambria.sms.request_failed',
            );
            $this->assertNotNull($failure);
            $this->assertNull($failure->context['http_status'] ?? null);
            $this->assertSame('connection', $failure->context['failure_type'] ?? null);
        }

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('573001234567', $logOutput);
        $this->assertStringNotContainsString('123456', $logOutput);
        $this->assertStringNotContainsString('private-bearer-token', $logOutput);
        $this->assertStringNotContainsString('private connection failure', $logOutput);
    }

    public function test_provider_authentication_rejection_invalidates_cached_token_without_retrying_sms(): void
    {
        $endpoints = $this->configureInalambria();
        Cache::flush();
        $cacheKey = 'inalambria:access-token:'.hash(
            'sha256',
            "https://rest.inalambria.com\0test-user\0test-password",
        );
        $smsRequests = 0;
        Http::preventStrayRequests();
        Http::fake([
            $endpoints['token_url'] => Http::response([
                'access_token' => 'first-bearer-token',
                'expires_in' => 14400,
            ]),
            $endpoints['sms_url'] => function () use (&$smsRequests, $cacheKey) {
                if ($smsRequests++ === 0) {
                    Cache::put(
                        $cacheKey,
                        Crypt::encryptString('second-bearer-token'),
                        now()->addHours(4),
                    );

                    return Http::response(['error' => 'Unauthorized'], 401);
                }

                return Http::response(['Status' => 'queued'], 200);
            },
        ]);
        $adapter = $this->app->make(InalambriaSmsAdapter::class);

        try {
            $adapter->send('573001234567', 'Tu código de verificación es 123456.');
            $this->fail('An authentication rejection must fail the current send.');
        } catch (InalambriaRequestException) {
            Http::assertSentCount(2);
        }

        $this->assertSame(
            'second-bearer-token',
            $this->app->make(InalambriaTokenProvider::class)->accessToken(),
        );
        Http::assertSentCount(2);

        $result = $adapter->send('573001234567', 'Tu código de verificación es 123456.');

        $this->assertSame(200, $result->httpStatus);
        Http::assertSentCount(3);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === $endpoints['sms_url']
            && $request->hasHeader('Authorization', 'Bearer first-bearer-token'));
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === $endpoints['sms_url']
            && $request->hasHeader('Authorization', 'Bearer second-bearer-token'));
    }

    /**
     * @return array{token_url: string, sms_url: string}
     */
    private function configureInalambria(): array
    {
        config([
            'app.key' => str_repeat('t', 32),
            'cache.default' => 'array',
            'services.inalambria.base_url' => 'https://rest.inalambria.com',
            'services.inalambria.username' => 'test-user',
            'services.inalambria.password' => 'test-password',
            'services.inalambria.connect_timeout' => 3,
            'services.inalambria.timeout' => 10,
        ]);

        return [
            'token_url' => 'https://rest.inalambria.com/token',
            'sms_url' => 'https://rest.inalambria.com/mtmessage',
        ];
    }

    private function useInstrumentationLogHandler(): TestHandler
    {
        config([
            'logging.channels.inalambria_test' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'debug',
            ],
        ]);
        Log::forgetChannel('inalambria_test');
        Log::setDefaultDriver('inalambria_test');

        $handler = Log::channel()->getLogger()->getHandlers()[0] ?? null;

        if (! $handler instanceof TestHandler) {
            throw new \LogicException('The integration test log handler was not configured.');
        }

        return $handler;
    }

    private function serializedLogOutput(TestHandler $handler): string
    {
        return json_encode(array_map(
            static fn (LogRecord $record): array => [
                'message' => $record->message,
                'context' => $record->context,
                'extra' => $record->extra,
            ],
            $handler->getRecords(),
        ), JSON_THROW_ON_ERROR);
    }
}
