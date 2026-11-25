<?php

namespace App\Enums;

enum UserAdministrationAuditResult: string
{
    case Succeeded = 'succeeded';

    case Unchanged = 'unchanged';

    case Denied = 'denied';
}
