<?php

namespace App\Enums;

enum UserAdministrationAuditAction: string
{
    case RoleAssigned = 'role_assigned';

    case IdentityClassified = 'identity_classified';

    case RootBootstrapped = 'root_bootstrapped';
}
