<?php

namespace App\Enums;

enum ProjectPriority: string
{
    case Low = 'low';

    case Normal = 'normal';

    case High = 'high';

    case Urgent = 'urgent';
}
