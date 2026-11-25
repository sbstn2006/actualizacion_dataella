<?php

namespace App\Services\Otp;

use App\Exceptions\OtpDeliveryException;
use App\Mail\OtpCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class LocalOtpEmailAdapter implements OtpEmailSender
{
    /**
     * @var list<string>
     */
    private const array LOCAL_SMTP_HOSTS = ['127.0.0.1', '::1', 'localhost'];

    public function send(User $user, string $code): void
    {
        $mailer = config('mail.mailers.smtp');
        $host = is_array($mailer) ? strtolower((string) ($mailer['host'] ?? '')) : '';
        $url = is_array($mailer) ? ($mailer['url'] ?? null) : null;

        if (! app()->environment('local')) {
            throw new OtpDeliveryException('El correo de prueba solo está disponible en desarrollo local.');
        }

        if (! in_array($host, self::LOCAL_SMTP_HOSTS, true) || filled($url)) {
            throw new OtpDeliveryException('El correo de prueba debe apuntar a un servidor SMTP local.');
        }

        try {
            Mail::mailer('smtp')->to($user->email)->send(new OtpCodeMail($code));
        } catch (TransportExceptionInterface $exception) {
            throw new OtpDeliveryException(
                'No fue posible entregar el correo al servidor SMTP local.',
                previous: $exception,
            );
        }
    }
}
