<?php

namespace App\Services\PhoneVerification;

interface PhoneVerificationSender
{
    public function shouldProcessInline(): bool;

    public function send(string $phoneE164, string $code): PhoneVerificationSendResult;
}
