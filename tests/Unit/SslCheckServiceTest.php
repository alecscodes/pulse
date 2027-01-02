<?php

use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Services\SslCheckResult;
use App\Services\SslCheckService;

/**
 * The service, trusting one more certificate authority.
 */
function sslServiceTrusting(string $certificatePath): SslCheckService
{
    return new class($certificatePath) extends SslCheckService
    {
        public function __construct(private string $certificatePath) {}

        protected function tlsOptions(string $host, bool $verify): array
        {
            return [...parent::tlsOptions($host, $verify), 'cafile' => $this->certificatePath];
        }
    };
}

test('check accepts a trusted certificate and reads its details', function () {
    [$server, $url, $path] = startTlsServer('localhost', 90);

    $result = sslServiceTrusting($path)->check("{$url}/path?query=1");

    expect($result->status)->toBe(SslStatus::Valid)
        ->and($result->error)->toBeNull()
        ->and($result->issuer)->toBe('Test CA')
        ->and($result->validFrom->isToday())->toBeTrue()
        ->and((int) round(now()->diffInDays($result->expiresAt)))->toBe(90);
});

test('check reports an expired certificate with its date', function () {
    [$server, $url, $path] = startTlsServer('localhost', 0);
    sleep(1);

    $result = sslServiceTrusting($path)->check($url);

    expect($result->status)->toBe(SslStatus::Expired)
        ->and($result->error)->toBe('Certificate has expired')
        ->and($result->issuer)->toBe('Test CA')
        ->and($result->expiresAt->isPast())->toBeTrue();
});

test('check reports a certificate nobody trusts', function () {
    [$server, $url] = startTlsServer('localhost', 90);

    $result = (new SslCheckService)->check($url);

    expect($result->status)->toBe(SslStatus::Invalid)
        ->and($result->error)->toContain('not trusted')
        ->and($result->expiresAt->isFuture())->toBeTrue();
});

test('check reports a certificate for another host', function () {
    [$server, $url, $path] = startTlsServer('other.test', 90);

    $result = sslServiceTrusting($path)->check($url);

    expect($result->status)->toBe(SslStatus::Invalid)
        ->and($result->error)->toBe('Certificate was issued for another host');
});

test('a server that does not answer is unreachable, not expired', function () {
    $result = (new SslCheckService)->check('https://localhost:1');

    expect($result->status)->toBe(SslStatus::Unreachable)
        ->and($result->expiresAt)->toBeNull();
});

test('check refuses URLs that are not HTTPS', function () {
    $result = (new SslCheckService)->check('http://example.com');

    expect($result->status)->toBe(SslStatus::Unreachable)
        ->and($result->error)->toBe('URL is not HTTPS');
});

test('refresh stores the certificate on the monitor', function () {
    $monitor = Monitor::factory()->create(['url' => 'https://example.com', 'ssl_notified_threshold' => 7]);

    (new SslCheckService)->refresh($monitor, new SslCheckResult(SslStatus::Valid, 'Test CA', now()->subDay(), now()->addDays(89)));
    $monitor->refresh();

    expect($monitor->ssl_status)->toBe(SslStatus::Valid)
        ->and($monitor->ssl_issuer)->toBe('Test CA')
        ->and($monitor->ssl_days_until_expiration)->toBe(89)
        ->and($monitor->ssl_last_checked_at)->not->toBeNull()
        ->and($monitor->ssl_notified_threshold)->toBeNull();
});

test('refresh keeps the known certificate while the server is unreachable', function () {
    $monitor = Monitor::factory()->create([
        'url' => 'https://example.com',
        'ssl_status' => SslStatus::Valid,
        'ssl_issuer' => 'Test CA',
        'ssl_expires_at' => now()->addDays(20),
        'ssl_notified_threshold' => 30,
    ]);

    (new SslCheckService)->refresh($monitor, new SslCheckResult(SslStatus::Unreachable, error: 'Connection refused'));
    $monitor->refresh();

    expect($monitor->ssl_status)->toBe(SslStatus::Unreachable)
        ->and($monitor->ssl_error_message)->toBe('Connection refused')
        ->and($monitor->ssl_issuer)->toBe('Test CA')
        ->and($monitor->ssl_days_until_expiration)->toBe(20)
        ->and($monitor->ssl_notified_threshold)->toBe(30);
});
