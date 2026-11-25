<?php

namespace App\Enums;

enum CompanyAccessScope: string
{
    case Commercial = 'commercial';

    case ClientAdministration = 'client_administration';
}
