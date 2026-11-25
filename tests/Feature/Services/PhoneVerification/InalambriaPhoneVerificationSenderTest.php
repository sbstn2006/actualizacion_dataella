<?php

namespace Tests\Feature\Services\PhoneVerification;

use App\Enums\PhoneVerificationSendOutcome;
use App\Services\Otp\InalambriaSmsAdapter;
use App\Services\Otp\InalambriaSmsResult;
use App\Services\PhoneVerification\InalambriaPhoneVerificationSender;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class InalambriaPhoneVerificationSenderTest extends TestCase
{
    public function test_http_200_and_provider_status_zero_are_accepted_with_response_metadata(): void
    {
        Http::preventStrayRequests();
        config(['services.phone_verification.inalambria_enabled' => true]);
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldReceive('send')
            ->once()
            ->with('573001234567', 'Tu código de verificación DATAella es 123456. No lo compartas.')
            ->andReturn(new InalambriaSmsResult(200, 0, 'transaction-123', 'message-456'));

        $result = (new InalambriaPhoneVerificationSender($adapter))->send('+573001234567', '123456');

        $this->assertSame(PhoneVerificationSendOutcome::Accepted, $result->outcome);
        $this->assertSame(200, $result->httpStatus);
        $this->assertSame(0, $result->providerStatus);
        $this->assertSame('transaction-123', $result->transactionNumber);
        $this->assertSame('message-456', $result->customMessageId);
        $this->assertNull($result->failureCode);
    }

    public function test_http_200_and_string_provider_status_zero_are_accepted(): void
    {
        Http::preventStrayRequests();
        config(['services.phone_verification.inalambria_enabled' => true]);
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldReceive('send')
            ->once()
            ->andReturn(new InalambriaSmsResult(200, '0', null, null));

        $result = (new InalambriaPhoneVerificationSender($adapter))->send('+573001234567', '123456');

        $this->assertSame(PhoneVerificationSendOutcome::Accepted, $result->outcome);
        $this->assertSame('0', $result->providerStatus);
    }

    public function test_unconfirmed_provider_status_remains_uncertain(): void
    {
        Http::preventStrayRequests();
        config(['services.phone_verification.inalambria_enabled' => true]);
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldReceive('send')
            ->once()
            ->andReturn(new InalambriaSmsResult(200, 'queued', 'transaction-123', 'message-456'));

        $result = (new InalambriaPhoneVerificationSender($adapter))->send('+573001234567', '123456');

        $this->assertSame(PhoneVerificationSendOutcome::Uncertain, $result->outcome);
        $this->assertSame('provider_status_unconfirmed', $result->failureCode);
        $this->assertSame('queued', $result->providerStatus);
        $this->assertSame('transaction-123', $result->transactionNumber);
        $this->assertSame('message-456', $result->customMessageId);
    }

    public function test_status_zero_without_http_200_remains_uncertain(): void
    {
        Http::preventStrayRequests();
        config(['services.phone_verification.inalambria_enabled' => true]);
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldReceive('send')
            ->once()
            ->andReturn(new InalambriaSmsResult(201, '0', 'transaction-123', 'message-456'));

        $result = (new InalambriaPhoneVerificationSender($adapter))->send('+573001234567', '123456');

        $this->assertSame(PhoneVerificationSendOutcome::Uncertain, $result->outcome);
        $this->assertSame('provider_status_unconfirmed', $result->failureCode);
    }
}
