<?php

namespace App\Services\Otp;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

final class InalambriaRequestException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        string $message,
        public readonly bool $requestMayHaveBeenAccepted = false,
    ) {
        parent::__construct($message);
    }
}
