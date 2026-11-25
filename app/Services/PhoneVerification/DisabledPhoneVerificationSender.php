<?php

namespace App\Services\PhoneVerification;

class DisabledPhoneVerificationSender implements PhoneVerificationSender
{
    public function shouldProcessInline(): bool
    {
        return true;
    }

    public function send(string $phoneE164, string $code): PhoneVerificationSendResult
    {
        return PhoneVerificationSendResult::rejected('sender_disabled');
    }
}
