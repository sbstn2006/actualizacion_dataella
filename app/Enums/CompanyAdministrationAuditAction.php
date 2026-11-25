<?php

namespace App\Enums;

enum CompanyAdministrationAuditAction: string
{
    case CompanyCreated = 'company_created';

    case CompanyUpdated = 'company_updated';

    case CompanyStatusChanged = 'company_status_changed';

    case CompanyDirectoryViewed = 'company_directory_viewed';

    case CompanyViewed = 'company_viewed';

    case AccessAssigned = 'access_assigned';

    case AccessRevoked = 'access_revoked';
}
