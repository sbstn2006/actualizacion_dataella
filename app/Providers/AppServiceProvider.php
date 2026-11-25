<?php

namespace App\Providers;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use App\Services\Otp\LocalOtpEmailAdapter;
use App\Services\Otp\MasterbaseOtpEmailAdapter;
use App\Services\Otp\OtpEmailSender;
use App\Services\PhoneVerification\DisabledPhoneVerificationSender;
use App\Services\PhoneVerification\InalambriaPhoneVerificationSender;
use App\Services\PhoneVerification\PhoneVerificationSender;
use App\Services\PhoneVerification\SimulatedPhoneVerificationSender;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            OtpEmailSender::class,
            function (Application $app): OtpEmailSender {
                $configuredDriver = config('services.otp_email_driver');

                if ($app->environment('local')) {
                    $driver = $configuredDriver === null || $configuredDriver === ''
                        ? 'local'
                        : $configuredDriver;

                    return match ($driver) {
                        'local' => $app->make(LocalOtpEmailAdapter::class),
                        'masterbase' => $app->make(MasterbaseOtpEmailAdapter::class),
                        default => throw new InvalidArgumentException('El proveedor OTP configurado no es válido.'),
                    };
                }

                $driver = $configuredDriver === null || $configuredDriver === ''
                    ? 'masterbase'
                    : $configuredDriver;

                return match ($driver) {
                    'masterbase' => $app->make(MasterbaseOtpEmailAdapter::class),
                    default => throw new LogicException('En entornos no locales solo se permite el proveedor Masterbase para correo OTP.'),
                };
            },
        );

        $this->app->bind(
            PhoneVerificationSender::class,
            function (Application $app): PhoneVerificationSender {
                $configuredDriver = config('services.phone_verification.driver');
                $driver = is_string($configuredDriver) && $configuredDriver !== ''
                    ? $configuredDriver
                    : ($app->environment('local', 'testing') ? 'simulated' : 'disabled');

                return match ($driver) {
                    'simulated' => $app->environment('local', 'testing')
                        ? $app->make(SimulatedPhoneVerificationSender::class)
                        : throw new LogicException('El simulador telefónico solo se permite en local y testing.'),
                    'disabled' => $app->make(DisabledPhoneVerificationSender::class),
                    'inalambria' => config('services.phone_verification.inalambria_enabled') === true
                        ? $app->make(InalambriaPhoneVerificationSender::class)
                        : $app->make(DisabledPhoneVerificationSender::class),
                    default => throw new InvalidArgumentException('El proveedor de verificación telefónica configurado no es válido.'),
                };
            },
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (SystemPermissionCode::cases() as $permissionCode) {
            Gate::define(
                $permissionCode->value,
                static fn (User $user): bool => $user->hasSystemPermission($permissionCode),
            );
        }
    }
}
