<?php

namespace App\Services\PhoneVerification;

use InvalidArgumentException;

class ColombianMobileNumber
{
    public static function clean(string $input): string
    {
        return preg_replace('/[\s().-]/u', '', trim($input)) ?? '';
    }

    public static function isValid(string $input): bool
    {
        return preg_match('/^(?:\+?57)?3\d{9}\z/', $input) === 1;
    }

    public static function normalize(string $input): string
    {
        $cleaned = self::clean($input);

        if (! self::isValid($cleaned)) {
            throw new InvalidArgumentException('El número móvil colombiano no tiene un formato válido.');
        }

        $digits = ltrim($cleaned, '+');

        return str_starts_with($digits, '57')
            ? '+'.$digits
            : '+57'.$digits;
    }

    public static function fingerprint(string $phoneE164): string
    {
        return hash_hmac('sha256', $phoneE164, (string) config('app.key'));
    }
}
