<?php

use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Services\SslCheckResult;
use App\Services\SslCheckService;
use Illuminate\Support\Facades\Http;

/**
 * Let every certificate check end with the given result.
 */
function fakeCertificates(SslCheckResult $result, ?int $times = null): void
{
    $service = Mockery::mock(SslCheckService::class)->makePartial();
    $expectation = $service->shouldReceive('check')->andReturn($result);

    if ($times !== null) {
        $expectation->times($times);
    }

    app()->instance(SslCheckService::class, $service);
}

test('ssl:check command checks all active HTTPS monitors', function () {
    fakeCertificates(new SslCheckResult(SslStatus::Valid, 'Test CA', now()->subDay(), now()->addDays(89)), times: 1);

    $https = Monitor::factory()->create(['url' => 'https://example.com']);
    $http = Monitor::factory()->create(['url' => 'http://example.com']);
    $inactive = Monitor::factory()->create(['url' => 'https://inactive.com', 'is_active' => false]);

    $this->artisan('ssl:check')->expectsOutputToContain('https://example.com')->assertSuccessful();

    expect($https->refresh()->ssl_status)->toBe(SslStatus::Valid)
        ->and($http->refresh()->ssl_status)->toBeNull()
        ->and($inactive->refresh()->ssl_status)->toBeNull();
});

test('ssl:check command never sends a notification', function (SslCheckResult $result) {
    configureTelegram();
    fakeCertificates($result);
    Monitor::factory()->create(['url' => 'https://example.com']);

    $this->artisan('ssl:check')->expectsOutputToContain($result->status->value)->assertSuccessful();

    Http::assertNothingSent();
})->with([
    'expiring' => fn () => new SslCheckResult(SslStatus::Valid, 'Test CA', now()->subDays(80), now()->addDays(5)),
    'expired' => fn () => new SslCheckResult(SslStatus::Expired, 'Test CA', now()->subYear(), now()->subDays(5), 'Certificate has expired'),
    'unreachable' => fn () => new SslCheckResult(SslStatus::Unreachable, error: 'Connection refused'),
]);

test('ssl:check command continues after a monitor that breaks', function () {
    $service = Mockery::mock(SslCheckService::class)->makePartial();
    $service->shouldReceive('check')->with('https://broken.com')->andThrow(new RuntimeException('Boom'));
    $service->shouldReceive('check')->with('https://example.com')->andReturn(new SslCheckResult(SslStatus::Valid, 'Test CA', now(), now()->addDays(89)));
    app()->instance(SslCheckService::class, $service);

    Monitor::factory()->create(['url' => 'https://broken.com']);
    $working = Monitor::factory()->create(['url' => 'https://example.com']);

    $this->artisan('ssl:check')->assertSuccessful();

    expect($working->refresh()->ssl_status)->toBe(SslStatus::Valid);
});

test('ssl:check command handles no active HTTPS monitors', function () {
    Monitor::factory()->create(['url' => 'http://example.com']);

    $this->artisan('ssl:check')->expectsOutputToContain('No active HTTPS monitors found.')->assertSuccessful();
});
