<?php

namespace App\Console\Commands;

use App\Enums\PhoneVerificationDispatchStatus;
use App\Models\PhoneVerificationDispatch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Command;

#[Description('Purge terminal SMS dispatches older than 90 days.')]
class PurgePhoneVerificationDispatchHistory extends Command
{
    private const int TERMINAL_RETENTION_DAYS = 90;

    protected $signature = 'phone-verification:purge-dispatch-history';

    public function handle(): int
    {
        $purged = PhoneVerificationDispatch::query()
            ->whereNotIn('status', [
                PhoneVerificationDispatchStatus::Queued->value,
                PhoneVerificationDispatchStatus::Sending->value,
                PhoneVerificationDispatchStatus::Uncertain->value,
                PhoneVerificationDispatchStatus::UncertainClosed->value,
            ])
            ->where('updated_at', '<=', now()->subDays(self::TERMINAL_RETENTION_DAYS))
            ->limit(100)
            ->delete();

        $this->info(sprintf('Purged %d terminal SMS dispatches older than %d days.', $purged, self::TERMINAL_RETENTION_DAYS));

        return self::SUCCESS;
    }
}
