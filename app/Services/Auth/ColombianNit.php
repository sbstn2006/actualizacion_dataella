<?php

namespace App\Services\Auth;

final class ColombianNit
{
    private const array WEIGHTS = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];

    public static function isValid(string $nit, string $verificationDigit): bool
    {
        return preg_match('/^\d{1,15}$/', $nit) === 1
            && preg_match('/^\d$/', $verificationDigit) === 1
            && self::verificationDigit($nit) === $verificationDigit;
    }

    public static function verificationDigit(string $nit): string
    {
        if (preg_match('/^\d{1,15}$/', $nit) !== 1) {
            throw new \InvalidArgumentException('El NIT debe contener entre 1 y 15 dígitos.');
        }

        $digits = array_reverse(str_split($nit));
        $sum = 0;

        foreach ($digits as $position => $digit) {
            $sum += (int) $digit * self::WEIGHTS[$position];
        }

        $remainder = $sum % 11;
        $verificationDigit = $remainder < 2 ? $remainder : 11 - $remainder;

        return (string) $verificationDigit;
    }
}
