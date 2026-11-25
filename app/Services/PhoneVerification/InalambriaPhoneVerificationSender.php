<?php

namespace App\Services\PhoneVerification;

use App\Services\Otp\InalambriaRequestException;
use App\Services\Otp\InalambriaSmsAdapter;
use Throwable;

class InalambriaPhoneVerificationSender implements PhoneVerificationSender
{
    public function __construct(
        private readonly InalambriaSmsAdapter $adapter,
    ) {}

    public function shouldProcessInline(): bool
    {
        return false;
    }

    public function send(string $phoneE164, string $code): PhoneVerificationSendResult
    {
        if (config('services.phone_verification.inalambria_enabled') !== true) {
            return PhoneVerificationSendResult::rejected('sender_disabled');
        }

        if (
            preg_match('/\A\+573\d{9}\z/', $phoneE164) !== 1
            || preg_match('/\A\d{6}\z/', $code) !== 1
        ) {
            return PhoneVerificationSendResult::rejected('invalid_payload');
        }

        $message = "Tu código de verificación DATAella es {$code}. No lo compartas.";

        try {
            $result = $this->adapter->send(substr($phoneE164, 1), $message);
        } catch (InalambriaRequestException $exception) {
            return $exception->requestMayHaveBeenAccepted
                ? PhoneVerificationSendResult::uncertain(failureCode: 'provider_result_unknown')
                : PhoneVerificationSendResult::rejected('provider_request_not_started');
        } catch (Throwable) {
            return PhoneVerificationSendResult::uncertain(failureCode: 'unexpected_provider_error');
        }

        if (
            $result->httpStatus === 200
            && in_array($result->providerStatus, [0, '0'], true)
        ) {
            return PhoneVerificationSendResult::accepted(
                httpStatus: $result->httpStatus,
                providerStatus: $result->providerStatus,
                transactionNumber: $result->transactionNumber,
                customMessageId: $result->customMessageId,
            );
        }

        return PhoneVerificationSendResult::uncertain(
            httpStatus: $result->httpStatus,
            providerStatus: $result->providerStatus,
            transactionNumber: $result->transactionNumber,
            customMessageId: $result->customMessageId,
            failureCode: 'provider_status_unconfirmed',
        );
    }
}
