<?php

use App\Enums\DomainStatus;
use App\Models\Monitor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => fakeWhois());

test('domain:check command checks all active monitors', function () {
    fakeRdap([
        'example.com' => rdapAnswer(now()->addDays(365)->toIso8601ZuluString()),
        'test.com' => rdapAnswer(now()->addDays(200)->toIso8601ZuluString()),
    ]);

    $example = Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com']);
    $test = Monitor::factory()->create(['type' => 'website', 'url' => 'https://test.com']);
    $inactive = Monitor::factory()->create(['type' => 'website', 'url' => 'https://inactive.com', 'is_active' => false]);

    $this->artisan('domain:check')->expectsOutputToContain('example.com')->assertSuccessful();

    expect($example->refresh()->domain_days_until_expiration)->toBe(365)
        ->and($example->domain_last_checked_at)->not->toBeNull()
        ->and($test->refresh()->domain_days_until_expiration)->toBe(200)
        ->and($inactive->refresh()->domain_last_checked_at)->toBeNull();
});

test('domain:check command asks once for monitors that share a domain', function () {
    fakeRdap(['example.com' => rdapAnswer('2099-06-15T04:00:00Z')]);
    Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com']);
    Monitor::factory()->create(['type' => 'website', 'url' => 'https://shop.example.com/cart']);

    $this->artisan('domain:check')->assertSuccessful();

    expect(Monitor::whereDate('domain_expires_at', '2099-06-15')->count())->toBe(2);
    expect(Http::recorded(fn ($request) => str_contains($request->url(), 'rdap.test')))->toHaveCount(1);
});

test('domain:check command never sends a notification', function () {
    configureTelegram();
    fakeRdap(['example.com' => rdapAnswer(now()->addDays(3)->toIso8601ZuluString())]);
    Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com']);

    $this->artisan('domain:check')->assertSuccessful();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.telegram.org'));
});

test('domain:check command shows expired domains', function () {
    fakeRdap(['example.com' => rdapAnswer(now()->addYear()->toIso8601ZuluString(), ['redemption period'])]);
    Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com']);

    Artisan::call('domain:check');

    expect(Artisan::output())->toContain('expired');
});

test('domain:check command handles errors gracefully', function () {
    fakeRdap(['broken.com' => 500, 'example.com' => rdapAnswer('2099-06-15T04:00:00Z')]);
    $broken = Monitor::factory()->create(['type' => 'website', 'url' => 'https://broken.com']);
    $working = Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com']);

    $this->artisan('domain:check')->expectsOutputToContain('failed')->assertSuccessful();

    expect($broken->refresh()->domain_status)->toBe(DomainStatus::Failed)
        ->and($broken->domain_error_message)->toContain('HTTP 500')
        ->and($working->refresh()->domain_status)->toBe(DomainStatus::Registered);
});

test('domain:check command handles no active monitors', function () {
    Monitor::factory()->create(['url' => 'https://example.com', 'is_active' => false]);

    $this->artisan('domain:check')->expectsOutputToContain('No active website monitors found')->assertSuccessful();
});

test('domain:lookup command shows the source and saves nothing', function () {
    fakeRdap(['example.com' => rdapAnswer('2099-06-15T04:00:00Z')]);
    $monitor = Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com']);

    Artisan::call('domain:lookup', ['domain' => ['https://www.example.com', 'localhost']]);

    expect(Artisan::output())->toContain('example.com')
        ->toContain('2099-06-15')
        ->toContain('rdap')
        ->toContain('https://rdap.test/')
        ->toContain('No registrable domain');
    expect($monitor->refresh()->domain_expires_at)->toBeNull();
});
