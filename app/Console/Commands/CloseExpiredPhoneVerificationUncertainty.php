<?php

namespace App\Console\Commands;

use App\Services\PhoneVerification\PhoneVerificationDispatchProcessor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Command;

#[Description('Close an expired uncertain SMS dispatch without claiming delivery or rejection.')]
class CloseExpiredPhoneVerificationUncertainty extends Command
{
    protected $signature = 'phone-verification:close-expired-uncertain
        {dispatchUuid : Dispatch UUID}
        {operator : Operator identifier for the audit trail}
        {reference : Ticket or operational reference}
        {--confirm-no-active-worker : Confirm no uncoordinated worker can still submit this dispatch}';

    public function handle(PhoneVerificationDispatchProcessor $processor): int
    {
        $closed = $processor->closeExpiredUncertainty(
            (string) $this->argument('dispatchUuid'),
            (string) $this->argument('operator'),
            (string) $this->argument('reference'),
            (bool) $this->option('confirm-no-active-worker'),
        );

        if (! $closed) {
            $this->error('Dispatch was not closed. Confirm its UUID, expired challenge, uncertain state, expired lease, and worker status.');

            return self::FAILURE;
        }

        $this->info('Operationally closed as uncertain_closed. Provider acceptance and delivery remain unconfirmed.');

        return self::SUCCESS;
    }
}
