<?php

namespace App\Enums;

enum PhoneVerificationDispatchStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Uncertain = 'uncertain';
    case UncertainClosed = 'uncertain_closed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
