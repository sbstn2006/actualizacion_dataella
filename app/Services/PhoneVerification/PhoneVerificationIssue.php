<?php

namespace App\Services\PhoneVerification;

final readonly class PhoneVerificationIssue
{
    public function __construct(
        public bool $alreadyVerified,
        public ?string $simulatedCode,
    ) {}
}
