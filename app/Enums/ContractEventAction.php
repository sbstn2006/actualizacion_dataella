<?php

namespace App\Enums;

enum ContractEventAction: string
{
    case Created = 'created';

    case Activated = 'activated';

    case Renewed = 'renewed';

    case Suspended = 'suspended';

    case Resumed = 'resumed';

    case Cancelled = 'cancelled';

    case Added = 'added';
}
