<?php

namespace App\Enums;

enum ProjectRequirementStatus: string
{
    case Open = 'open';

    case InProgress = 'in_progress';

    case Done = 'done';

    case Cancelled = 'cancelled';
}
