<?php

namespace App\Enums;

enum CompanyAdministrationAuditResult: string
{
    case Succeeded = 'succeeded';

    case Unchanged = 'unchanged';

    case Denied = 'denied';
}
