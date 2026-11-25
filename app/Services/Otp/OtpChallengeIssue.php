<?php

namespace App\Services\Otp;

final readonly class OtpChallengeIssue
{
    public function __construct(
        public string $token,
        public string $code,
    ) {}
}
