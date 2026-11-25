<?php

namespace App\Console\Commands;

use App\Services\PhoneVerification\PhoneVerificationDispatchProcessor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Command;

#[Description('Process phone-verification SMS dispatches without automatic retries.')]
class ProcessPhoneVerificationDispatches extends Command
{
    protected $signature = 'phone-verification:process-dispatches {--batch=20 : Maximum dispatches to process}';

    public function handle(PhoneVerificationDispatchProcessor $processor): int
    {
        $counts = $processor->processBatch((int) $this->option('batch'));

        $this->info(sprintf(
            'SMS dispatches: accepted=%d rejected=%d uncertain=%d cancelled=%d expired=%d recovered=%d',
            $counts['accepted'],
            $counts['rejected'],
            $counts['uncertain'],
            $counts['cancelled'],
            $counts['expired'],
            $counts['recovered'],
        ));

        return self::SUCCESS;
    }
}
