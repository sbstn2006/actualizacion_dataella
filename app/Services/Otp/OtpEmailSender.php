<?php

namespace App\Services\Otp;

use App\Models\User;

interface OtpEmailSender
{
    public function send(User $user, string $code): void;
}
