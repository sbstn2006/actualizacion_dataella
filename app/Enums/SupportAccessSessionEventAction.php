<?php

namespace App\Enums;

enum SupportAccessSessionEventAction: string
{
    case Created = 'created';

    case Revoked = 'revoked';

    case Viewed = 'viewed';

    case ModuleAccessed = 'module_accessed';

    case AccessDenied = 'access_denied';
}
