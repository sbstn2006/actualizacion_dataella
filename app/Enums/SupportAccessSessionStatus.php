<?php

namespace App\Enums;

enum SupportAccessSessionStatus: string
{
    case Active = 'active';

    case Revoked = 'revoked';
}
