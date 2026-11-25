<?php

namespace App\Services\PhoneVerification;

use App\Enums\PhoneVerificationSendOutcome;

final readonly class PhoneVerificationSendResult
{
    public function __construct(
        public PhoneVerificationSendOutcome $outcome,
        public ?int $httpStatus = null,
        public string|int|null $providerStatus = null,
        public string|int|null $transactionNumber = null,
        public string|int|null $customMessageId = null,
        public ?string $failureCode = null,
    ) {}

    public static function accepted(
        ?int $httpStatus = null,
        string|int|null $providerStatus = null,
        string|int|null $transactionNumber = null,
        string|int|null $customMessageId = null,
    ): self {
        return new self(
            PhoneVerificationSendOutcome::Accepted,
            $httpStatus,
            $providerStatus,
            $transactionNumber,
            $customMessageId,
        );
    }

    public static function rejected(string $failureCode): self
    {
        return new self(PhoneVerificationSendOutcome::Rejected, failureCode: $failureCode);
    }

    public static function uncertain(
        ?int $httpStatus = null,
        string|int|null $providerStatus = null,
        string|int|null $transactionNumber = null,
        string|int|null $customMessageId = null,
        ?string $failureCode = null,
    ): self {
        return new self(
            PhoneVerificationSendOutcome::Uncertain,
            $httpStatus,
            $providerStatus,
            $transactionNumber,
            $customMessageId,
            $failureCode,
        );
    }
}
