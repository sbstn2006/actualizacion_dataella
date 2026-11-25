<?php

namespace App\Services\PhoneVerification;

class SimulatedPhoneVerificationSender implements PhoneVerificationSender
{
    public function shouldProcessInline(): bool
    {
        return true;
    }

    public function send(string $phoneE164, string $code): PhoneVerificationSendResult
    {
        // The controller exposes the code through a local-only flash; this adapter never sends network requests.
        return PhoneVerificationSendResult::accepted();
    }
}
