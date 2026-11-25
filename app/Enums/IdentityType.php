<?php

namespace App\Enums;

enum IdentityType: string
{
    case DataellaEmployee = 'dataella_employee';

    case CompanyEmployee = 'company_employee';

    case WhiteLabelEndUser = 'white_label_end_user';
}
