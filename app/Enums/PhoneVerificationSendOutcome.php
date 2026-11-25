<?php

namespace App\Enums;

enum PhoneVerificationSendOutcome: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Uncertain = 'uncertain';
}
