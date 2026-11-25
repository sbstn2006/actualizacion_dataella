<?php

namespace App\Enums;

enum PhoneVerificationChallengeStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Expired = 'expired';
    case AttemptsExceeded = 'attempts_exceeded';
    case Invalidated = 'invalidated';
    case DeliveryFailed = 'delivery_failed';
}
