<?php

namespace App\Console\Commands;

use App\Services\Otp\InalambriaRequestException;
use App\Services\Otp\InalambriaSmsAdapter;
use App\Services\PhoneVerification\ColombianMobileNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Send a confirmed test SMS through Inalambria from the local environment.')]
class SendInalambriaTestSms extends Command
{
    protected $signature = 'inalambria {phone : Colombian mobile number authorized to receive this test SMS}';

    public function handle(InalambriaSmsAdapter $adapter): int
    {
        if (! $this->laravel->environment('local')) {
            $this->error('This command is only available when APP_ENV=local.');

            return self::FAILURE;
        }

        if (config('services.phone_verification.inalambria_enabled') !== true) {
            $this->error('Inalambria SMS sending is disabled. Set INALAMBRIA_SMS_ENABLED=true in the local environment.');

            return self::FAILURE;
        }

        try {
            $phone = ColombianMobileNumber::normalize((string) $this->argument('phone'));
        } catch (InvalidArgumentException) {
            $this->error('Provide a valid Colombian mobile number.');

            return self::FAILURE;
        }

        $this->line("SMS test recipient: {$phone}");

        if (! $this->confirm("Send a real test SMS to {$phone}?", false)) {
            $this->info('No SMS was sent.');

            return self::SUCCESS;
        }

        try {
            $result = $adapter->send(
                substr($phone, 1),
                'Prueba tecnica de integracion DATAella. Este mensaje no contiene un codigo OTP.',
            );
        } catch (InalambriaRequestException) {
            $this->error('The Inalambria request failed or its result could not be confirmed. Check sanitized application logs.');

            return self::FAILURE;
        }

        $this->line('HTTP status: '.$result->httpStatus);
        $this->line('Provider Status: '.$this->displayProviderValue($result->providerStatus));
        $this->line('TransactionNumber: '.$this->displayProviderValue($result->transactionNumber));
        $this->line('CustomMessageId: '.$this->displayProviderValue($result->customMessageId));
        $this->warn('The HTTP response does not by itself confirm SMS acceptance or delivery.');

        return self::SUCCESS;
    }

    private function displayProviderValue(string|int|null $value): string
    {
        if ($value === null) {
            return 'not provided';
        }

        $value = (string) $value;

        if ($value === '' || mb_strlen($value) > 128 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return 'not displayable';
        }

        return $value;
    }
}
