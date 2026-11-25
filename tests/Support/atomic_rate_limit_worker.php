<?php

require dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

use App\Services\Auth\AtomicRateLimiter;
use Illuminate\Foundation\Application;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Tests\Support\RateLimitTestDatabase;

try {
    $encodedLimits = $argv[1] ?? '';
    $readyPath = $argv[2] ?? '';
    $barrierPath = $argv[3] ?? '';
    $json = base64_decode($encodedLimits, true);

    if ($json === false || $readyPath === '' || $barrierPath === '') {
        throw new RuntimeException('Argumentos de worker inválidos.');
    }

    $limits = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    $cache = RateLimitTestDatabase::repository();
    $application = new Application;
    $application->instance('env', 'testing');
    $limiter = new AtomicRateLimiter($cache, $application);

    if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
        throw new RuntimeException('No se pudo registrar el worker.');
    }

    $deadline = hrtime(true) + 15_000_000_000;

    while (! is_file($barrierPath)) {
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('Tiempo de espera agotado antes de la barrera.');
        }

        usleep(10_000);
    }

    try {
        $limiter->consume($limits, 'Por seguridad, espera antes de solicitar otro código.');
        echo 'accepted';
    } catch (ThrottleRequestsException) {
        echo 'limited';
    }
} catch (Throwable) {
    fwrite(STDERR, 'El worker de límites atómicos falló.');
    exit(1);
}
