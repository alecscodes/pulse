<?php

use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Models\Setting;
use App\Models\User;
use App\Services\SslCheckResult;
use App\Services\SslCheckService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo('2026-09-23 09:05');
    configureTelegram();
    fakeWhois();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
});

/**
 * A monitor whose domain the registry says expires in the given number of days.
 */
function monitorWithDomain(string $domain, int $days, array $attributes = []): Monitor
{
    fakeRdap([$domain => rdapAnswer(now()->addDays($days)->toDateString().'T12:00:00Z')]);

    return Monitor::factory()->create([
        'type' => 'website',
        'url' => "http://{$domain}",
        'domain_name' => $domain,
        'domain_source' => 'rdap',
        'domain_expires_at' => now()->addDays($days)->toDateString(),
        ...$attributes,
    ]);
}

function monitorWithCertificate(string $host, int $days, int $lifetime = 90, SslStatus $status = SslStatus::Valid): Monitor
{
    $expiresAt = now()->addDays($days);

    $service = Mockery::mock(SslCheckService::class)->makePartial();
    $service->shouldReceive('check')->andReturn(new SslCheckResult($status, 'Test CA', $expiresAt->copy()->subDays($lifetime), $expiresAt, $status === SslStatus::Invalid ? 'Certificate is not trusted' : null));
    app()->instance(SslCheckService::class, $service);

    return Monitor::factory()->create([
        'type' => 'website',
        'url' => "https://{$host}",
        'ssl_status' => $status,
        'ssl_valid_from' => $expiresAt->copy()->subDays($lifetime),
        'ssl_expires_at' => $expiresAt,
    ]);
}

test('one message lists every domain and certificate', function () {
    monitorWithDomain('example.com', 14);
    monitorWithDomain('example.org', 3);
    monitorWithCertificate('shop.example.net', 7);

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount(1)
        ->and(telegramMessages()[0])
        ->toContain('<b>example.com</b> expires in 14 days (2026-10-07)')
        ->toContain('<b>example.org</b> expires in 3 days (2026-09-26)')
        ->toContain('<b>shop.example.net</b> expires in 7 days (2026-09-30)');
});

test('nothing is sent when nothing expires soon', function () {
    monitorWithDomain('example.com', 200);

    $this->artisan('notifications:digest')->expectsOutputToContain('Nothing expires soon')->assertSuccessful();

    expect(telegramMessages())->toBeEmpty();
});

test('it goes out once a day, only in the morning', function () {
    monitorWithDomain('example.com', 14);

    foreach (['00:00', '03:15', '08:45'] as $time) {
        $this->travelTo("2026-09-23 {$time}");
        $this->artisan('notifications:digest');
        expect(telegramMessages())->toBeEmpty();
    }

    $this->travelTo('2026-09-23 09:00');
    $this->artisan('notifications:digest');
    $this->travelTo('2026-09-23 09:15');
    $this->artisan('notifications:digest');

    expect(telegramMessages())->toHaveCount(1);
});

test('the hour follows the configured timezone, in summer and in winter', function () {
    Setting::set('timezone', 'Europe/Bucharest');
    Setting::set('digest_hour', 8);

    $this->travelTo('2026-07-10 04:45');
    monitorWithDomain('example.com', 7);
    $this->artisan('notifications:digest');
    expect(telegramMessages())->toBeEmpty();

    $this->travelTo('2026-07-10 05:00');
    $this->artisan('notifications:digest');
    expect(telegramMessages())->toHaveCount(1);

    $this->travelTo('2026-12-10 05:45');
    Monitor::query()->delete();
    monitorWithDomain('example.org', 7);
    $this->artisan('notifications:digest');
    expect(telegramMessages())->toBeEmpty();

    $this->travelTo('2026-12-10 06:00');
    $this->artisan('notifications:digest');
    expect(telegramMessages())->toHaveCount(1);
});

test('a morning that was missed is made up for during the day, never at night', function () {
    monitorWithDomain('example.com', 14);

    $this->travelTo('2026-09-23 22:30');
    $this->artisan('notifications:digest');
    expect(telegramMessages())->toBeEmpty();

    $this->travelTo('2026-09-24 14:00');
    $this->artisan('notifications:digest');
    expect(telegramMessages())->toHaveCount(1)
        ->and(telegramMessages()[0])->toContain('expires in 13 days');
});

test('a domain is mentioned once per threshold', function () {
    fakeRdap(['example.com' => rdapAnswer('2026-10-24T12:00:00Z')]);
    monitorWithDomain('example.com', 31);

    $mentionedOn = [];

    for ($day = 0; $day <= 31; $day++) {
        $before = count(telegramMessages());
        $this->artisan('notifications:digest');

        if (count(telegramMessages()) > $before) {
            $mentionedOn[] = 31 - $day;
        }

        $this->travel(1)->days();
    }

    expect($mentionedOn)->toBe([30, 14, 7, 3, 1, 0]);
});

test('an expired domain is mentioned every morning', function () {
    monitorWithDomain('example.com', -2);

    $this->artisan('notifications:digest');
    $this->travel(1)->days();
    $this->artisan('notifications:digest');

    expect(telegramMessages())->toHaveCount(2)
        ->and(telegramMessages()[0])->toContain('expired 2 days ago')
        ->and(telegramMessages()[1])->toContain('expired 3 days ago');
});

test('a domain renewed since the last check is not mentioned', function () {
    $monitor = monitorWithDomain('example.com', 14);
    Http::swap(new Factory);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    fakeRdap(['example.com' => rdapAnswer('2027-10-07T12:00:00Z')]);

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toBeEmpty()
        ->and($monitor->refresh()->domain_expires_at->toDateString())->toBe('2027-10-07');
});

test('monitors that share a domain are one line', function () {
    monitorWithDomain('example.com', 14);
    monitorWithDomain('example.com', 14, ['url' => 'http://shop.example.com']);

    $this->artisan('notifications:digest');

    expect(substr_count(telegramMessages()[0], 'example.com'))->toBe(1);
});

test('a certificate that will renew itself is not mentioned yet', function () {
    monitorWithCertificate('example.com', 29, lifetime: 90);

    $this->artisan('notifications:digest');

    expect(telegramMessages())->toBeEmpty();
});

test('a certificate that lasts a year is mentioned a month ahead', function () {
    monitorWithCertificate('example.com', 29, lifetime: 365);

    $this->artisan('notifications:digest');

    expect(telegramMessages())->toHaveCount(1);
});

test('an invalid certificate is mentioned, an unreachable server is not', function () {
    monitorWithCertificate('example.com', 60, status: SslStatus::Invalid);

    $this->artisan('notifications:digest');
    expect(telegramMessages()[0])->toContain('<b>example.com</b> is invalid: certificate is not trusted');

    Monitor::query()->delete();
    monitorWithCertificate('example.org', 60, status: SslStatus::Unreachable);
    $this->travel(1)->days();

    $this->artisan('notifications:digest');
    expect(telegramMessages())->toHaveCount(1);
});

test('a digest that could not be delivered is tried again', function () {
    monitorWithDomain('example.com', 14);
    Http::swap(new Factory);
    fakeRdap(['example.com' => rdapAnswer('2026-10-07T12:00:00Z')]);
    Http::fake(['api.telegram.org/*' => Http::sequence()->pushStatus(400)->push(['ok' => true])]);

    $this->artisan('notifications:digest')->assertFailed();
    $this->travel(15)->minutes();
    $this->artisan('notifications:digest')->assertSuccessful();
    $this->travel(15)->minutes();
    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount(2);
});

test('paused monitors are not mentioned', function () {
    monitorWithDomain('example.com', 3, ['is_active' => false]);

    $this->artisan('notifications:digest');

    expect(telegramMessages())->toBeEmpty();
});

test('a long list fits in one Telegram message', function () {
    foreach (range(1, 60) as $number) {
        monitorWithDomain(str_repeat('a', 50)."{$number}.com", 7);
    }

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount(1)
        ->and(mb_strlen(strip_tags(telegramMessages()[0])))->toBeLessThan(4096)
        ->and(telegramMessages()[0])->toContain('…and 35 more');
});

test('what does not fit in the message is mentioned the next morning', function () {
    foreach (range(1, 30) as $number) {
        monitorWithDomain("number-{$number}.com", 7);
    }

    $this->artisan('notifications:digest')->assertSuccessful();
    $this->travelTo('2026-09-24 09:05');
    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount(2)
        ->and(telegramMessages()[0])->toContain('number-25.com', '…and 5 more')->not->toContain('number-26.com')
        ->and(telegramMessages()[1])->toContain('number-26.com', 'number-30.com')->not->toContain('number-25.com', 'more');
});

test('long names never make the message too long for Telegram', function () {
    foreach (range(1, 20) as $number) {
        monitorWithDomain(str_repeat('a', 55)."{$number}.com", 7);
        monitorWithCertificate(implode('.', array_fill(0, 3, str_repeat('a', 60))).".number-{$number}.com", 3);
    }

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount(1)
        ->and(mb_strlen(telegramMessages()[0]))->toBeLessThan(4096)
        ->and(telegramMessages()[0])->toContain('Domains', 'SSL certificates', 'more');
});

test('the monitors of administrators come first', function () {
    monitorWithDomain('urgent.com', 1, ['user_id' => User::factory()->create(['is_admin' => false])]);
    monitorWithDomain('admin-site.com', 14, ['user_id' => User::factory()->admin()->create()]);

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages()[0])->toMatch('/admin-site\.com.*urgent\.com/s');
});

test('a certificate is mentioned once per threshold', function () {
    monitorWithCertificate('example.com', 7);

    $this->artisan('notifications:digest')->assertSuccessful();
    $this->travelTo('2026-09-24 09:05');
    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount(1);
});

test('what turns up after the summary waits for the next morning', function () {
    monitorWithDomain('example.com', 7);
    $resumedLater = monitorWithDomain('example.org', 8, ['is_active' => false]);
    $this->artisan('notifications:digest')->assertSuccessful();

    $resumedLater->update(['is_active' => true]);
    $this->travelTo('2026-09-23 10:05');
    $this->artisan('notifications:digest')->assertSuccessful();
    expect(telegramMessages())->toHaveCount(1);

    $this->travelTo('2026-09-24 09:05');
    $this->artisan('notifications:digest')->assertSuccessful();
    expect(telegramMessages())->toHaveCount(2)
        ->and(telegramMessages()[1])->toContain('example.org')->not->toContain('example.com');
});

test('the summary says in words how much time is left', function (int $days, string $expected) {
    monitorWithDomain('example.com', $days);

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages()[0])->toContain("<b>example.com</b> {$expected}");
})->with([
    [-5, 'expired 5 days ago (2026-09-18)'],
    [-1, 'expired yesterday (2026-09-22)'],
    [0, 'expires today (2026-09-23)'],
    [1, 'expires tomorrow (2026-09-24)'],
    [2, 'expires in 2 days (2026-09-25)'],
]);

test('three subdomains of a renewed .it domain are not mentioned, and of an expired one are one line', function (string $status, int $messages) {
    fakeRdap([]);
    fakeWhois([
        'whois.iana.org it' => 'whois: whois.nic.it',
        'whois.nic.it example.it' => "Domain: example.it\nStatus: {$status}\nExpire Date: 2026-09-19",
    ]);

    // As the version before 2027 left them: with a date, without a domain.
    foreach (['www', 'app', 'cloud'] as $subdomain) {
        Monitor::factory()->create(['type' => 'website', 'url' => "http://{$subdomain}.example.it", 'domain_expires_at' => '2026-09-19']);
    }

    $this->artisan('notifications:digest')->assertSuccessful();

    expect(telegramMessages())->toHaveCount($messages);

    if ($messages === 1) {
        expect(telegramMessages()[0])->toContain('<b>example.it</b> expired 4 days ago (2026-09-19)')
            ->and(substr_count(telegramMessages()[0], '•'))->toBe(1);
    }
})->with([
    'renewed' => ['ok / autoRenewPeriod', 0],
    'expired' => ['inactive / noRegistrar', 1],
]);
