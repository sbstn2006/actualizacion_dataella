<?php

namespace App\Enums;

enum PhoneVerificationOutcome
{
    case Verified;
    case IncorrectCode;
    case Expired;
    case AttemptsExceeded;
    case Unavailable;
}
