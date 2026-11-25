<?php

namespace App\Enums;

enum OtpChallengeStatus: string
{
    case Ready = 'ready';
    case DeliveryPending = 'delivery_pending';
    case DeliveryRejected = 'delivery_rejected';
    case DeliveryUncertain = 'delivery_uncertain';
    case Verified = 'verified';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case Locked = 'locked';
    case Inactive = 'inactive';
    case Unavailable = 'unavailable';
}
