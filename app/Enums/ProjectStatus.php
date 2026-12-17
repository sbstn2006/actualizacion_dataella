<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Planning = 'planning';

    case InProgress = 'in_progress';

    case Review = 'review';

    case Completed = 'completed';

    case Cancelled = 'cancelled';
}
