<?php

namespace App\Enums;

enum UserAccessAssignmentEventAction: string
{
    case CompanyUserAssociated = 'company_user_associated';

    case ModuleAssigned = 'module_assigned';

    case ModuleConfirmed = 'module_confirmed';

    case ModuleRevoked = 'module_revoked';

    case ActionAssigned = 'action_assigned';

    case ActionConfirmed = 'action_confirmed';

    case ActionRevoked = 'action_revoked';
}
