<?php

namespace App\Enums;

enum RoleCode: string
{
    case Root = 'root';

    case DataellaAdministrator = 'dataella_administrator';

    case DataellaCommercial = 'dataella_commercial';

    case DataellaSupport = 'dataella_support';

    case CompanyAdministrator = 'company_administrator';

    case OperationalUser = 'operational_user';
}
