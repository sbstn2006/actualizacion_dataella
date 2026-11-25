<?php

namespace App\Enums;

enum ContractPeriodStatus: string
{
    case Draft = 'draft';

    case Active = 'active';

    case Suspended = 'suspended';

    case Cancelled = 'cancelled';

    case Expired = 'expired';
}
