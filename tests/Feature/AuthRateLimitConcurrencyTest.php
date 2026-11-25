<?php

namespace Tests\Feature;

use App\Services\Auth\AtomicRateLimiter;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\RateLimitTestDatabase;

class AuthRateLimitConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RateLimitTestDatabase::verifyDatabaseAndCacheTables();
        $this->assertInstanceOf(DatabaseStore::class, RateLimitTestDatabase::repository()->getStore());
    }

    public function test_concurrent_requests_for_the_same_login_respect_the_exact_limit(): void
    {
        $key = 'auth:login:'.hash('sha256', '192.0.2.10|operator@example.test');
        $limit = [[
            'key' => $key,
            'max_attempts' => 3,
            'decay_seconds' => 60,
        ]];

        $results = $this->runSimultaneously(array_fill(0, 8, $limit));

        $this->assertSame(3, count(array_filter($results, fn (string $result): bool => $result === 'accepted')));
        $this->assertSame(5, count(array_filter($results, fn (string $result): bool => $result === 'limited')));
    }

    public function test_concurrent_otp_issue_reservations_for_the_same_user_admit_one_request(): void
    {
        $userSignature = hash('sha256', 'user:101');
        $ipSignature = hash('sha256', '192.0.2.20');
        $limits = [
            [
                'key' => 'auth:otp-issue:cooldown:user:'.$userSignature,
                'max_attempts' => 1,
                'decay_seconds' => 60,
            ],
            [
                'key' => 'auth:otp-issue:window:user:'.$userSignature,
                'max_attempts' => 3,
                'decay_seconds' => 900,
            ],
            [
                'key' => 'auth:otp-issue:window:ip:'.$ipSignature,
                'max_attempts' => 10,
                'decay_seconds' => 900,
            ],
        ];

        $results = $this->runSimultaneously(array_fill(0, 8, $limits));

        $this->assertSame(1, count(array_filter($results, fn (string $result): bool => $result === 'accepted')));
        $this->assertSame(7, count(array_filter($results, fn (string $result): bool => $result === 'limited')));
    }

    public function test_concurrent_otp_issuance_for_different_users_does_not_exceed_the_shared_ip_limit(): void
    {
        $ipSignature = hash('sha256', '192.0.2.30');
        $limitSets = [];

        foreach ([201, 202] as $userId) {
            $userSignature = hash('sha256', 'user:'.$userId);
            $limitSets[] = [
                [
                    'key' => 'auth:otp-issue:cooldown:user:'.$userSignature,
                    'max_attempts' => 1,
                    'decay_seconds' => 60,
                ],
                [
                    'key' => 'auth:otp-issue:window:user:'.$userSignature,
                    'max_attempts' => 3,
                    'decay_seconds' => 900,
                ],
                [
                    'key' => 'auth:otp-issue:window:ip:'.$ipSignature,
                    'max_attempts' => 10,
                    'decay_seconds' => 900,
                ],
            ];
        }

        $results = $this->runSimultaneously($limitSets);

        $this->assertSame(['accepted', 'accepted'], $results);
    }

    /**
     * @param  list<list<array{key: string, max_attempts: int, decay_seconds: int}>>  $limitSets
     * @return list<string>
     */
    private function runSimultaneously(array $limitSets): array
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dataella-auth-rate-limit-'.bin2hex(random_bytes(8));

        if (! mkdir($directory, 0700)) {
            throw new \RuntimeException('No se pudo preparar el directorio temporal de concurrencia.');
        }

        $barrierPath = $directory.DIRECTORY_SEPARATOR.'start';
        $processes = [];
        $readyPaths = [];

        try {
            foreach ($limitSets as $index => $limits) {
                $readyPath = $directory.DIRECTORY_SEPARATOR.'worker-'.$index.'.ready';
                $readyPaths[] = $readyPath;
                $encodedLimits = base64_encode(json_encode($limits, JSON_THROW_ON_ERROR));
                $workerPath = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR
                    .'Support'.DIRECTORY_SEPARATOR.'atomic_rate_limit_worker.php';

                $process = new Process([
                    PHP_BINARY,
                    $workerPath,
                    $encodedLimits,
                    $readyPath,
                    $barrierPath,
                ], dirname(__DIR__, 2));
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }

            $deadline = hrtime(true) + 15_000_000_000;

            while (count(array_filter($readyPaths, 'is_file')) < count($readyPaths)) {
                if (hrtime(true) >= $deadline) {
                    throw new \RuntimeException('Los procesos concurrentes no alcanzaron la barrera.');
                }

                usleep(10_000);
            }

            if (file_put_contents($barrierPath, 'start', LOCK_EX) === false) {
                throw new \RuntimeException('No se pudo liberar la barrera de concurrencia.');
            }

            $results = [];

            foreach ($processes as $process) {
                $process->wait();

                if (! $process->isSuccessful()) {
                    throw new \RuntimeException('Falló un proceso de concurrencia: '.$process->getErrorOutput());
                }

                $results[] = trim($process->getOutput());
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }

            foreach ([...$readyPaths, $barrierPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            if (is_dir($directory)) {
                rmdir($directory);
            }

            $cache = RateLimitTestDatabase::repository();
            $application = new Application;
            $application->instance('env', 'testing');
            $limiter = new AtomicRateLimiter($cache, $application);
            $keys = array_unique(array_column(
                array_merge(...$limitSets),
                'key',
            ));

            foreach ($keys as $key) {
                $limiter->clear($key, 'Limpieza de clave de prueba.');
            }
        }
    }
}
