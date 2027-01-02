<?php

use App\Enums\DomainStatus;
use App\Models\Monitor;
use App\Models\Setting;
use App\Services\DomainExpirationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->travelTo('2026-09-23 10:00');
    fakeWhois();
});

function websiteMonitor(array $attributes = []): Monitor
{
    return Monitor::factory()->create(['type' => 'website', 'url' => 'https://www.example.com/path?query=1', ...$attributes]);
}

test('refresh asks the registry for the registrable domain of the URL', function () {
    fakeRdap(['example.com' => rdapAnswer('2027-06-15T04:00:00Z')]);
    $monitor = websiteMonitor();

    app(DomainExpirationService::class)->refresh($monitor);
    $monitor->refresh();

    expect($monitor->domain_name)->toBe('example.com')
        ->and($monitor->domain_status)->toBe(DomainStatus::Registered)
        ->and($monitor->domain_source)->toBe('rdap')
        ->and($monitor->domain_expires_at->toDateString())->toBe('2027-06-15')
        ->and($monitor->domain_days_until_expiration)->toBe(265)
        ->and($monitor->domain_last_checked_at->toDateTimeString())->toBe('2026-09-23 10:00:00');
});

test('addresses without a registered domain are skipped without an error', function (array $attributes) {
    $monitor = websiteMonitor($attributes);

    $result = app(DomainExpirationService::class)->refresh($monitor);

    expect($result->status)->toBe(DomainStatus::NotApplicable)
        ->and($monitor->domain_expires_at)->toBeNull()
        ->and($monitor->domain_error_message)->toBeNull();

    Http::assertNothingSent();
})->with([
    'ip monitor' => [['type' => 'ip', 'url' => '203.0.113.5']],
    'website on an ip' => [['url' => 'http://203.0.113.5:8080']],
    'localhost' => [['url' => 'http://localhost']],
]);

test('WHOIS is used when the registry has no RDAP server', function () {
    fakeRdap(['other.com' => 404]);
    fakeWhois([
        'whois.iana.org' => "domain: RO\nwhois:        whois.rotld.ro\n",
        'whois.rotld.ro' => "  Domain Name: example.ro\n  Registered On: 2001-05-06\n  Expires On: 2027-02-14\n",
    ]);

    $result = app(DomainExpirationService::class)->lookup('example.ro');

    expect($result->status)->toBe(DomainStatus::Registered)
        ->and($result->source)->toBe('whois')
        ->and($result->server)->toBe('whois.rotld.ro')
        ->and($result->expiresAt->toDateString())->toBe('2027-02-14');
});

test('WHOIS is used when RDAP fails', function () {
    fakeRdap(['example.com' => 500]);
    fakeWhois([
        'whois.iana.org' => 'whois: whois.verisign-grs.com',
        'whois.verisign-grs.com domain example.com' => "Domain Name: EXAMPLE.COM\nRegistry Expiry Date: 2027-06-15T04:00:00Z\n",
    ]);

    expect(app(DomainExpirationService::class)->lookup('example.com')->expiresAt->toDateString())->toBe('2027-06-15');
});

test('a registry that does not publish the date is not an error', function () {
    fakeRdap(['example.com' => rdapAnswer(null)]);
    $monitor = websiteMonitor();

    app(DomainExpirationService::class)->refresh($monitor);

    expect($monitor->domain_status)->toBe(DomainStatus::NotPublished)
        ->and($monitor->domain_error_message)->toBeNull()
        ->and($monitor->domain_expires_at)->toBeNull();
});

test('a date entered by hand is used when the registry does not publish one', function () {
    fakeRdap(['example.com' => rdapAnswer(null)]);
    $monitor = websiteMonitor(['domain_manual_expires_at' => '2027-01-10']);

    app(DomainExpirationService::class)->refresh($monitor);

    expect($monitor->domain_expires_at->toDateString())->toBe('2027-01-10')
        ->and($monitor->domain_source)->toBe('manual');
});

test('the registry date wins over a date entered by hand', function () {
    fakeRdap(['example.com' => rdapAnswer('2027-06-15T04:00:00Z')]);
    $monitor = websiteMonitor(['domain_manual_expires_at' => '2027-01-10']);

    app(DomainExpirationService::class)->refresh($monitor);

    expect($monitor->domain_expires_at->toDateString())->toBe('2027-06-15')
        ->and($monitor->domain_source)->toBe('rdap');
});

test('a failed lookup keeps the date that is already known', function () {
    fakeRdap(['example.com' => 500]);
    $monitor = websiteMonitor([
        'domain_name' => 'example.com',
        'domain_status' => DomainStatus::Registered,
        'domain_source' => 'rdap',
        'domain_expires_at' => '2027-06-15',
        'domain_notified_threshold' => 30,
    ]);

    app(DomainExpirationService::class)->refresh($monitor);
    $monitor->refresh();

    expect($monitor->domain_status)->toBe(DomainStatus::Failed)
        ->and($monitor->domain_error_message)->not->toBeNull()
        ->and($monitor->domain_expires_at->toDateString())->toBe('2027-06-15')
        ->and($monitor->domain_source)->toBe('rdap')
        ->and($monitor->domain_notified_threshold)->toBe(30);
});

test('a failed lookup is not remembered', function () {
    Http::fake([
        'data.iana.org/*' => Http::response(['services' => [[['com'], ['https://rdap.test/']]]]),
        'rdap.test/*' => Http::sequence()->pushStatus(500)->push(rdapAnswer('2027-06-15T04:00:00Z')),
    ]);

    $service = app(DomainExpirationService::class);

    expect($service->lookup('example.com')->status)->toBe(DomainStatus::Failed)
        ->and($service->lookup('example.com')->status)->toBe(DomainStatus::Registered);
});

test('the date of a previous domain is forgotten even when the new lookup fails', function () {
    fakeRdap(['example.com' => 500]);
    $monitor = websiteMonitor([
        'domain_name' => 'old-domain.com',
        'domain_source' => 'rdap',
        'domain_expires_at' => '2027-06-15',
        'domain_notified_threshold' => 7,
    ]);

    app(DomainExpirationService::class)->refresh($monitor);

    expect($monitor->domain_name)->toBe('example.com')
        ->and($monitor->domain_expires_at)->toBeNull()
        ->and($monitor->domain_notified_threshold)->toBeNull();
});

test('a renewal starts the reminders over', function () {
    fakeRdap(['example.com' => rdapAnswer('2028-06-15T04:00:00Z')]);
    $monitor = websiteMonitor(['domain_name' => 'example.com', 'domain_expires_at' => '2027-06-15', 'domain_notified_threshold' => 3]);

    app(DomainExpirationService::class)->refresh($monitor);

    expect($monitor->domain_notified_threshold)->toBeNull();
});

test('an unpaid domain is expired even though the registry has moved its date', function () {
    fakeRdap(['example.com' => rdapAnswer('2027-09-20T04:00:00Z', ['redemption period'])]);

    expect(app(DomainExpirationService::class)->lookup('example.com')->status)->toBe(DomainStatus::Expired);
});

test('the grace period after an automatic renewal is not an expired domain', function () {
    fakeRdap(['example.com' => rdapAnswer('2027-09-20T04:00:00Z', ['auto renew period', 'active'])]);

    expect(app(DomainExpirationService::class)->lookup('example.com')->status)->toBe(DomainStatus::Registered);
});

test('a registry that renews a domain before it moves the date is understood over rdap too', function () {
    $this->travelTo('2026-09-23 09:00');
    fakeRdap(['example.com' => rdapAnswer('2026-09-20T04:00:00Z', ['auto renew period', 'active'])]);

    expect(app(DomainExpirationService::class)->lookup('example.com'))
        ->status->toBe(DomainStatus::Registered)
        ->expiresAt->toDateString()->toBe('2027-09-20');
});

test('a short rate limit is waited out', function () {
    Sleep::fake();
    Http::fake([
        'data.iana.org/*' => Http::response(['services' => [[['com'], ['https://rdap.test/']]]]),
        'rdap.test/*' => Http::sequence()->pushStatus(429, ['Retry-After' => '2'])->push(rdapAnswer('2027-06-15T04:00:00Z')),
    ]);

    expect(app(DomainExpirationService::class)->lookup('example.com')->status)->toBe(DomainStatus::Registered);
    Sleep::assertSleptTimes(1);
});

test('the bundled server list is used while IANA cannot be reached', function () {
    Http::fake([
        'data.iana.org/*' => Http::failedConnection(),
        'rdap.verisign.com/*' => Http::response(rdapAnswer('2027-06-15T04:00:00Z')),
    ]);

    $result = app(DomainExpirationService::class)->lookup('example.com');

    expect($result->status)->toBe(DomainStatus::Registered)
        ->and($result->server)->toStartWith('https://rdap.verisign.com/');
});

test('the server list survives the database cache store', function () {
    config(['cache.default' => 'database']);
    Cache::flush();
    fakeRdap(['example.com' => rdapAnswer('2027-06-15T04:00:00Z')]);
    $service = app(DomainExpirationService::class);

    $service->lookup('example.com');
    $result = $service->lookup('example.com');

    expect($result->expiresAt->toDateString())->toBe('2027-06-15');
    Http::assertSentCount(3);
});

test('monitor domain days are computed from today', function () {
    $monitor = Monitor::factory()->create(['domain_expires_at' => '2026-09-24']);

    $this->travelTo('2026-09-23 23:59');
    expect($monitor->domain_days_until_expiration)->toBe(1);

    $this->travelTo('2026-09-24 12:00');
    expect($monitor->domain_days_until_expiration)->toBe(0);

    $this->travelTo('2026-09-25 00:01');
    expect($monitor->domain_days_until_expiration)->toBe(-1);
});

test('today follows the configured timezone', function () {
    Setting::set('timezone', 'Pacific/Auckland');
    $monitor = Monitor::factory()->create(['domain_expires_at' => '2026-09-25']);

    // Already the 24th in Auckland.
    $this->travelTo('2026-09-23 20:00');
    expect($monitor->domain_days_until_expiration)->toBe(1);
});
