<?php

namespace App\Services\Otp;

final readonly class InalambriaSmsResult
{
    public function __construct(
        public int $httpStatus,
        public string|int|null $providerStatus,
        public string|int|null $transactionNumber,
        public string|int|null $customMessageId,
    ) {}
}
