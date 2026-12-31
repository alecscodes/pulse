<?php

use App\Enums\SslStatus;
use App\Models\Monitor;
use App\Services\SslCheckResult;
use App\Services\SslCheckService;

/**
 * Serve a certificate on a local port until the test ends.
 *
 * @return array{int, string} the port and the path of the certificate, to trust it
 */
function serveCertificate(string $commonName, int $validDays): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $csr = openssl_csr_new(['commonName' => $commonName, 'organizationName' => 'Test CA'], $key, ['digest_alg' => 'sha256']);
    $certificate = openssl_csr_sign($csr, null, $key, $validDays, ['digest_alg' => 'sha256'], random_int(1, 999999));

    openssl_x509_export($certificate, $certificatePem);
    openssl_pkey_export($key, $keyPem);

    $path = tempnam(sys_get_temp_dir(), 'pulse-cert');
    file_put_contents($path, $certificatePem.$keyPem);

    $script = <<<'PHP'
        $context = stream_context_create(['ssl' => ['local_cert' => $argv[1]]]);
        $server = stream_socket_server('ssl://127.0.0.1:0', $code, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
        echo parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT), "\n";
        for ($i = 0; $i < 10; $i++) { if ($client = @stream_socket_accept($server, 5)) { fclose($client); } }
        PHP;

    $process = proc_open([PHP_BINARY, '-r', $script, '--', $path], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    $port = (int) fgets($pipes[1]);

    test()->servers = [...test()->servers, [$process, $path]];

    return [$port, $path];
}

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

beforeEach(fn () => $this->servers = []);

afterEach(function () {
    foreach ($this->servers as [$process, $path]) {
        proc_terminate($process);
        unlink($path);
    }
});

test('check accepts a trusted certificate and reads its details', function () {
    [$port, $path] = serveCertificate('localhost', 90);

    $result = sslServiceTrusting($path)->check("https://localhost:{$port}/path?query=1");

    expect($result->status)->toBe(SslStatus::Valid)
        ->and($result->error)->toBeNull()
        ->and($result->issuer)->toBe('Test CA')
        ->and($result->validFrom->isToday())->toBeTrue()
        ->and((int) round(now()->diffInDays($result->expiresAt)))->toBe(90);
});

test('check reports an expired certificate with its date', function () {
    [$port, $path] = serveCertificate('localhost', 0);
    sleep(1);

    $result = sslServiceTrusting($path)->check("https://localhost:{$port}");

    expect($result->status)->toBe(SslStatus::Expired)
        ->and($result->error)->toBe('Certificate has expired')
        ->and($result->issuer)->toBe('Test CA')
        ->and($result->expiresAt->isPast())->toBeTrue();
});

test('check reports a certificate nobody trusts', function () {
    [$port] = serveCertificate('localhost', 90);

    $result = (new SslCheckService)->check("https://localhost:{$port}");

    expect($result->status)->toBe(SslStatus::Invalid)
        ->and($result->error)->toContain('not trusted')
        ->and($result->expiresAt->isFuture())->toBeTrue();
});

test('check reports a certificate for another host', function () {
    [$port, $path] = serveCertificate('other.test', 90);

    $result = sslServiceTrusting($path)->check("https://localhost:{$port}");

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
