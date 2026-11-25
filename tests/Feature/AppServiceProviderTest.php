<?php

namespace Tests\Feature;

use App\Enums\PhoneVerificationSendOutcome;
use App\Services\Otp\LocalOtpEmailAdapter;
use App\Services\Otp\MasterbaseOtpEmailAdapter;
use App\Services\Otp\OtpEmailSender;
use App\Services\PhoneVerification\DisabledPhoneVerificationSender;
use App\Services\PhoneVerification\InalambriaPhoneVerificationSender;
use App\Services\PhoneVerification\PhoneVerificationSender;
use App\Services\PhoneVerification\SimulatedPhoneVerificationSender;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class AppServiceProviderTest extends TestCase
{
    public function test_local_environment_uses_local_adapter_by_default(): void
    {
        $this->app->instance('env', 'local');
        config(['services.otp_email_driver' => null]);
        $this->app->forgetInstance(OtpEmailSender::class);

        $this->assertInstanceOf(LocalOtpEmailAdapter::class, $this->app->make(OtpEmailSender::class));
    }

    public function test_local_environment_can_select_local_adapter(): void
    {
        $this->app->instance('env', 'local');
        config(['services.otp_email_driver' => 'local']);
        $this->app->forgetInstance(OtpEmailSender::class);

        $this->assertInstanceOf(LocalOtpEmailAdapter::class, $this->app->make(OtpEmailSender::class));
    }

    public function test_local_environment_can_select_masterbase_adapter(): void
    {
        $this->app->instance('env', 'local');
        config(['services.otp_email_driver' => 'masterbase']);
        $this->app->forgetInstance(OtpEmailSender::class);

        $this->assertInstanceOf(MasterbaseOtpEmailAdapter::class, $this->app->make(OtpEmailSender::class));
    }

    public function test_masterbase_can_be_selected_in_production_environment(): void
    {
        $this->app->instance('env', 'production');
        config(['services.otp_email_driver' => 'masterbase']);
        $this->app->forgetInstance(OtpEmailSender::class);

        $this->assertInstanceOf(MasterbaseOtpEmailAdapter::class, $this->app->make(OtpEmailSender::class));
    }

    public function test_local_adapter_is_rejected_outside_local_environment(): void
    {
        $this->app->instance('env', 'production');
        config(['services.otp_email_driver' => 'local']);
        $this->app->forgetInstance(OtpEmailSender::class);
        $this->expectException(LogicException::class);

        $this->app->make(OtpEmailSender::class);
    }

    public function test_unknown_provider_is_rejected_outside_local_environment(): void
    {
        $this->app->instance('env', 'production');
        config(['services.otp_email_driver' => 'unknown']);
        $this->app->forgetInstance(OtpEmailSender::class);
        $this->expectException(LogicException::class);

        $this->app->make(OtpEmailSender::class);
    }

    public function test_non_local_environment_keeps_masterbase_as_the_default_adapter(): void
    {
        $this->app->instance('env', 'production');
        config(['services.otp_email_driver' => null]);
        $this->app->forgetInstance(OtpEmailSender::class);

        $this->assertInstanceOf(MasterbaseOtpEmailAdapter::class, $this->app->make(OtpEmailSender::class));
    }

    public function test_unknown_local_provider_fails_safely(): void
    {
        $this->app->instance('env', 'local');
        config(['services.otp_email_driver' => 'unknown']);
        $this->app->forgetInstance(OtpEmailSender::class);
        $this->expectException(InvalidArgumentException::class);

        $this->app->make(OtpEmailSender::class);
    }

    public function test_phone_verification_uses_simulator_by_default_in_local_environment(): void
    {
        $this->app->instance('env', 'local');
        config([
            'services.phone_verification.driver' => null,
            'services.phone_verification.inalambria_enabled' => false,
            'services.inalambria.username' => 'configured-user',
            'services.inalambria.password' => 'configured-password',
        ]);
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $this->assertInstanceOf(SimulatedPhoneVerificationSender::class, $this->app->make(PhoneVerificationSender::class));
    }

    public function test_phone_verification_is_disabled_by_default_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'production');
        config([
            'services.phone_verification.driver' => null,
            'services.phone_verification.inalambria_enabled' => false,
        ]);
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $this->assertInstanceOf(DisabledPhoneVerificationSender::class, $this->app->make(PhoneVerificationSender::class));
    }

    public function test_explicit_inalambria_driver_stays_disabled_without_enable_flag(): void
    {
        config([
            'services.phone_verification.driver' => 'inalambria',
            'services.phone_verification.inalambria_enabled' => false,
        ]);
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $this->assertInstanceOf(DisabledPhoneVerificationSender::class, $this->app->make(PhoneVerificationSender::class));
    }

    public function test_disabled_inalambria_sender_makes_no_http_requests(): void
    {
        Http::preventStrayRequests();
        config([
            'services.phone_verification.driver' => 'inalambria',
            'services.phone_verification.inalambria_enabled' => false,
        ]);
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $sender = $this->app->make(PhoneVerificationSender::class);

        $this->assertTrue($sender->shouldProcessInline());
        $this->assertSame(
            PhoneVerificationSendOutcome::Rejected,
            $sender->send('+573001234567', '123456')->outcome,
        );
        Http::assertSentCount(0);
    }

    public function test_inalambria_requires_both_explicit_driver_and_enable_flag(): void
    {
        config([
            'services.phone_verification.driver' => 'inalambria',
            'services.phone_verification.inalambria_enabled' => true,
        ]);
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $this->assertInstanceOf(InalambriaPhoneVerificationSender::class, $this->app->make(PhoneVerificationSender::class));
    }

    public function test_phone_verification_rejects_simulator_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'production');
        config(['services.phone_verification.driver' => 'simulated']);
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->expectException(LogicException::class);

        $this->app->make(PhoneVerificationSender::class);
    }

    public function test_phone_verification_rejects_unknown_driver(): void
    {
        config(['services.phone_verification.driver' => 'unknown']);
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->expectException(InvalidArgumentException::class);

        $this->app->make(PhoneVerificationSender::class);
    }
}
