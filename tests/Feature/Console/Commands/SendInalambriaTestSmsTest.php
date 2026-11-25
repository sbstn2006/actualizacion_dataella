<?php

namespace Tests\Feature\Console\Commands;

use App\Services\Otp\InalambriaRequestException;
use App\Services\Otp\InalambriaSmsAdapter;
use App\Services\Otp\InalambriaSmsResult;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class SendInalambriaTestSmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.phone_verification.inalambria_enabled' => true]);
        $this->app->instance('env', 'local');
    }

    public function test_rejects_non_local_environment_without_invoking_the_adapter(): void
    {
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldNotReceive('send');
        $this->app->instance(InalambriaSmsAdapter::class, $adapter);
        $this->app->instance('env', 'testing');

        $this->artisan('inalambria', ['phone' => '3001234567'])
            ->assertExitCode(1);
    }

    public function test_rejects_disabled_sending_without_invoking_the_adapter(): void
    {
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldNotReceive('send');
        $this->app->instance(InalambriaSmsAdapter::class, $adapter);
        config(['services.phone_verification.inalambria_enabled' => false]);

        $this->artisan('inalambria', ['phone' => '3001234567'])
            ->assertExitCode(1);
    }

    public function test_cancelled_confirmation_does_not_send_a_message(): void
    {
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldNotReceive('send');
        $this->app->instance(InalambriaSmsAdapter::class, $adapter);

        $this->artisan('inalambria', ['phone' => '3001234567'])
            ->expectsOutputToContain('+573001234567')
            ->expectsQuestion('Send a real test SMS to +573001234567?', false)
            ->expectsOutputToContain('No SMS was sent.')
            ->assertExitCode(0);
    }

    public function test_sends_only_after_confirmation_and_reports_provider_response_without_claiming_delivery(): void
    {
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldReceive('send')
            ->once()
            ->with(
                '573001234567',
                'Prueba tecnica de integracion DATAella. Este mensaje no contiene un codigo OTP.',
            )
            ->andReturn(new InalambriaSmsResult(200, 'QUEUED', 'txn-123', 'msg-456'));
        $this->app->instance(InalambriaSmsAdapter::class, $adapter);

        $this->artisan('inalambria', ['phone' => '+57 300 123 4567'])
            ->expectsQuestion('Send a real test SMS to +573001234567?', 'yes')
            ->expectsOutputToContain('HTTP status: 200')
            ->expectsOutputToContain('Provider Status: QUEUED')
            ->expectsOutputToContain('TransactionNumber: txn-123')
            ->expectsOutputToContain('CustomMessageId: msg-456')
            ->expectsOutputToContain('does not by itself confirm SMS acceptance or delivery')
            ->assertExitCode(0);
    }

    public function test_rejects_invalid_phone_without_invoking_the_adapter(): void
    {
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldNotReceive('send');
        $this->app->instance(InalambriaSmsAdapter::class, $adapter);

        $this->artisan('inalambria', ['phone' => '123'])
            ->assertExitCode(1);
    }

    public function test_reports_provider_request_failure_without_exposing_exception_details(): void
    {
        $adapter = Mockery::mock(InalambriaSmsAdapter::class);
        $adapter->shouldReceive('send')
            ->once()
            ->andThrow(new InalambriaRequestException('private-token-and-credential-data'));
        $this->app->instance(InalambriaSmsAdapter::class, $adapter);

        $this->artisan('inalambria', ['phone' => '3001234567'])
            ->expectsQuestion('Send a real test SMS to +573001234567?', 'yes')
            ->expectsOutputToContain('The Inalambria request failed or its result could not be confirmed.')
            ->assertExitCode(1);
    }
}
