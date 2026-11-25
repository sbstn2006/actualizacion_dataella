<?php

namespace App\Enums;

enum PhoneVerificationDispatchAttemptOutcome: string
{
    case InFlight = 'in_flight';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Uncertain = 'uncertain';
    case NotSent = 'not_sent';
}
