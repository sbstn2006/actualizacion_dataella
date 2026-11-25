<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

class PhoneVerificationDeliveryException extends RuntimeException implements ShouldntReport
{
    public function __construct()
    {
        parent::__construct('No fue posible enviar el código de verificación.');
    }
}
