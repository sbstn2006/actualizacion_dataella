<?php

namespace App\Enums;

enum UserAccessAssignmentStatus: string
{
    case Active = 'active';

    case Revoked = 'revoked';
}
