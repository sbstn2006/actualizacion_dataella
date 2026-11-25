<?php

namespace Tests\Feature\Services\Otp;

use App\Services\Otp\InalambriaRequestException;
use App\Services\Otp\InalambriaTokenProvider;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class InalambriaTokenProviderTest extends TestCase
{
    public function test_token_is_encrypted_in_cache_and_reused_while_valid(): void
    {
        $this->configureInalambria();
        Cache::flush();
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.inalambria.com/token' => Http::response([
                'access_token' => 'private-bearer-token',
                'expires_in' => 180,
            ]),
        ]);

        $provider = $this->app->make(InalambriaTokenProvider::class);

        $this->assertSame('private-bearer-token', $provider->accessToken());
        $this->travel(60)->seconds();
        $this->assertSame('private-bearer-token', $provider->accessToken());

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://rest.inalambria.com/token'
            && $request->data() === ['grant_type' => 'password']
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-user:test-password')));

        $cacheKey = 'inalambria:access-token:'.hash(
            'sha256',
            "https://rest.inalambria.com\0test-user\0test-password",
        );
        $this->assertNotSame('private-bearer-token', Cache::get($cacheKey));
    }

    public function test_token_cache_is_scoped_to_the_configured_api_base_url(): void
    {
        $this->configureInalambria();
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.inalambria.com/token' => Http::response([
                'access_token' => 'primary-api-token',
                'expires_in' => 14400,
            ]),
            'https://alternate.inalambria.com/token' => Http::response([
                'access_token' => 'alternate-api-token',
                'expires_in' => 14400,
            ]),
        ]);
        $provider = $this->app->make(InalambriaTokenProvider::class);

        $primaryToken = $provider->accessToken();
        config(['services.inalambria.base_url' => 'https://alternate.inalambria.com']);
        $alternateToken = $provider->accessToken();

        $this->assertSame('primary-api-token', $primaryToken);
        $this->assertSame('alternate-api-token', $alternateToken);
        Http::assertSentCount(2);
    }

    public function test_expired_cached_token_is_fetched_again(): void
    {
        $this->configureInalambria();
        Cache::flush();
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.inalambria.com/token' => Http::sequence()
                ->push(['access_token' => 'first-bearer-token', 'expires_in' => 120])
                ->push(['access_token' => 'second-bearer-token', 'expires_in' => 120]),
        ]);
        $provider = $this->app->make(InalambriaTokenProvider::class);

        $firstToken = $provider->accessToken();
        $this->travel(61)->seconds();
        $secondToken = $provider->accessToken();

        $this->assertSame('first-bearer-token', $firstToken);
        $this->assertSame('second-bearer-token', $secondToken);
        Http::assertSentCount(2);
    }

    public function test_http_failure_is_logged_without_credentials_or_response_body(): void
    {
        $this->configureInalambria();
        Cache::flush();
        $handler = $this->useInstrumentationLogHandler();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.inalambria.com/token' => Http::sequence()
                ->push([
                    'error' => 'private response body private-bearer-token test-password',
                ], 401)
                ->push([
                    'access_token' => 'retry-bearer-token',
                    'expires_in' => 14400,
                ]),
        ]);
        $provider = $this->app->make(InalambriaTokenProvider::class);

        try {
            $provider->accessToken();
            $this->fail('A failed token response must not return a token.');
        } catch (InalambriaRequestException) {
            $this->assertSame(1, count($handler->getRecords()));
        }

        $record = $handler->getRecords()[0];
        $this->assertSame('inalambria.token.request_failed', $record->message);
        $this->assertSame(401, $record->context['http_status'] ?? null);
        $this->assertSame('http_error', $record->context['failure_type'] ?? null);
        $this->assertIsFloat($record->context['request_duration_ms'] ?? null);
        $cacheKey = 'inalambria:access-token:'.hash(
            'sha256',
            "https://rest.inalambria.com\0test-user\0test-password",
        );
        $this->assertNull(Cache::get($cacheKey));

        $this->assertSame('retry-bearer-token', $provider->accessToken());
        Http::assertSentCount(2);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('test-user', $logOutput);
        $this->assertStringNotContainsString('test-password', $logOutput);
        $this->assertStringNotContainsString('private-bearer-token', $logOutput);
        $this->assertStringNotContainsString('private response body', $logOutput);
        $this->assertStringNotContainsString('retry-bearer-token', $logOutput);
    }

    public function test_connection_failure_is_logged_without_the_exception_message(): void
    {
        $this->configureInalambria();
        Cache::flush();
        $handler = $this->useInstrumentationLogHandler();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.inalambria.com/token' => Http::failedConnection('private connection failure test-password'),
        ]);

        try {
            $this->app->make(InalambriaTokenProvider::class)->accessToken();
            $this->fail('A failed token connection must not return a token.');
        } catch (InalambriaRequestException) {
            $this->assertSame(1, count($handler->getRecords()));
        }

        $record = $handler->getRecords()[0];
        $this->assertSame('inalambria.token.request_failed', $record->message);
        $this->assertSame('connection', $record->context['failure_type'] ?? null);
        $this->assertNull($record->context['http_status'] ?? null);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('private connection failure', $logOutput);
        $this->assertStringNotContainsString('test-password', $logOutput);
    }

    public function test_malformed_token_response_fails_without_caching_a_token(): void
    {
        $this->configureInalambria();
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            'https://rest.inalambria.com/token' => Http::response([
                'access_token' => 'malformed-response-token',
                'expires_in' => 60,
            ]),
        ]);
        $cacheKey = 'inalambria:access-token:'.hash(
            'sha256',
            "https://rest.inalambria.com\0test-user\0test-password",
        );

        try {
            $this->app->make(InalambriaTokenProvider::class)->accessToken();
            $this->fail('A malformed token response must not return a token.');
        } catch (InalambriaRequestException) {
            $this->assertNull(Cache::get($cacheKey));
        }

        Http::assertSentCount(1);
    }

    public function test_concurrent_processes_share_one_token_request_using_the_file_lock(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inalambria-token-concurrency-'.bin2hex(random_bytes(8));
        $cachePath = $directory.DIRECTORY_SEPARATOR.'cache';
        $lockPath = $directory.DIRECTORY_SEPARATOR.'locks';
        $counterPath = $directory.DIRECTORY_SEPARATOR.'request-count';
        $gatePath = $directory.DIRECTORY_SEPARATOR.'start';
        $workerCount = 3;

        mkdir($cachePath, recursive: true);
        mkdir($lockPath, recursive: true);
        file_put_contents($counterPath, '0');

        $script = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
    'cache.default' => 'file',
    'cache.stores.file.path' => __CACHE_PATH__,
    'cache.stores.file.lock_path' => __LOCK_PATH__,
    'services.inalambria.base_url' => 'https://rest.inalambria.com',
    'services.inalambria.username' => 'test-user',
    'services.inalambria.password' => 'test-password',
    'services.inalambria.connect_timeout' => 3,
    'services.inalambria.timeout' => 10,
]);

$counterPath = __COUNTER_PATH__;
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake([
    'https://rest.inalambria.com/token' => function () use ($counterPath) {
        $counter = fopen($counterPath, 'c+');
        flock($counter, LOCK_EX);
        $requestCount = (int) stream_get_contents($counter);
        ftruncate($counter, 0);
        rewind($counter);
        fwrite($counter, (string) ($requestCount + 1));
        fflush($counter);
        flock($counter, LOCK_UN);
        fclose($counter);
        usleep(300000);

        return \Illuminate\Support\Facades\Http::response([
            'access_token' => 'shared-concurrent-token',
            'expires_in' => 14400,
        ]);
    },
]);

file_put_contents(__READY_PATH__, 'ready');
$deadline = microtime(true) + 15;
while (! is_file(__GATE_PATH__)) {
    if (microtime(true) >= $deadline) {
        throw new \RuntimeException('Concurrent test start gate timed out.');
    }

    usleep(10000);
}

$token = $app->make(\App\Services\Otp\InalambriaTokenProvider::class)->accessToken();
file_put_contents(__RESULT_PATH__, $token);
PHP;

        $processes = [];

        try {
            for ($worker = 0; $worker < $workerCount; $worker++) {
                $workerScript = str_replace(
                    [
                        '__AUTOLOAD__',
                        '__BOOTSTRAP__',
                        '__CACHE_PATH__',
                        '__LOCK_PATH__',
                        '__COUNTER_PATH__',
                        '__READY_PATH__',
                        '__GATE_PATH__',
                        '__RESULT_PATH__',
                    ],
                    [
                        var_export(base_path('vendor/autoload.php'), true),
                        var_export(base_path('bootstrap/app.php'), true),
                        var_export($cachePath, true),
                        var_export($lockPath, true),
                        var_export($counterPath, true),
                        var_export($directory.DIRECTORY_SEPARATOR.'ready-'.$worker, true),
                        var_export($gatePath, true),
                        var_export($directory.DIRECTORY_SEPARATOR.'result-'.$worker, true),
                    ],
                    $script,
                );
                $process = new Process([PHP_BINARY, '-r', $workerScript], base_path());
                $process->start();
                $processes[] = $process;
            }

            $readyFiles = array_map(
                static fn (int $worker): string => $directory.DIRECTORY_SEPARATOR.'ready-'.$worker,
                range(0, $workerCount - 1),
            );
            $readyDeadline = microtime(true) + 15;
            while (count(array_filter($readyFiles, 'is_file')) < $workerCount) {
                if (microtime(true) >= $readyDeadline) {
                    $this->fail('Concurrent token workers did not reach the start gate.');
                }

                usleep(10000);
            }

            file_put_contents($gatePath, 'start');

            foreach ($processes as $worker => $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $this->assertSame(
                    'shared-concurrent-token',
                    file_get_contents($directory.DIRECTORY_SEPARATOR.'result-'.$worker),
                );
            }

            $this->assertSame('1', file_get_contents($counterPath));
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            File::deleteDirectory($directory);
        }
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
