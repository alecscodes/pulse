<?php

use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\User;
use App\Services\MonitorCheckService;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeoutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Stub SPA browser validation so content-validation tests stay deterministic.
 */
function fakeBrowserContentValidation(string $title, string $textContent = ''): void
{
    Process::fake(function (PendingProcess $process) use ($title, $textContent) {
        $command = $process->command;

        if (
            is_array($command)
            && ($command[0] ?? null) === 'node'
            && str_contains((string) ($command[1] ?? ''), 'validate-spa-content.js')
        ) {
            return Process::result(output: json_encode([
                'title' => $title,
                'textContent' => $textContent,
            ], JSON_THROW_ON_ERROR));
        }

        return Process::result();
    });
}

test('checkConnectivity returns true when any target answers', function () {
    Http::fake([
        'www.google.com/*' => Http::failedConnection(),
        'www.cloudflare.com/*' => Http::response('Too many requests', 429),
        'www.apple.com/*' => Http::failedConnection(),
    ]);

    $service = new MonitorCheckService;

    expect($service->checkConnectivity())->toBeTrue();
});

test('checkConnectivity returns false when internet is down', function () {
    Http::fake(function () {
        throw new Exception('Connection timeout');
    });

    $service = new MonitorCheckService;

    expect($service->checkConnectivity())->toBeFalse();
});

test('checkMonitor returns up status for successful request', function () {
    Http::fake([
        'example.com' => Http::response('<html><title>Test</title></html>', 200),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => false,
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('up');
    expect($result['status_code'])->toBe(200);
    expect($result['response_time'])->toBeInt();
});

test('checkMonitor returns down status for failed request', function () {
    Http::fake([
        'example.com' => Http::response('Not Found', 404),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('down');
    expect($result['status_code'])->toBe(404);
});

test('checkMonitor returns down status for connection error', function () {
    Http::fake(function () {
        throw new Exception('Connection refused');
    });

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('down');
    expect($result['error_message'])->toContain('Connection refused');
});

test('checkMonitor returns up status for temporary system errors', function () {
    Http::fake(function () {
        throw new Exception('proc_open(): posix_spawn() failed: Resource temporarily unavailable');
    });

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('up');
    expect($result['error_message'])->toContain('proc_open');
});

test('checkMonitor validates content when enable_content_validation is true', function () {
    Http::fake([
        'example.com' => Http::response('<html><title>Expected Title</title><body>Expected Content</body></html>', 200),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Expected Title',
        'expected_content' => 'Expected Content',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('up');
    expect($result['content_valid'])->toBeTrue();
});

test('checkMonitor returns down when content validation fails', function () {
    Http::fake([
        'example.com' => Http::response('<html><title>Wrong Title</title></html>', 200),
    ]);

    fakeBrowserContentValidation('Wrong Title');

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Expected Title',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('down');
    expect($result['content_valid'])->toBeFalse();
    expect($result['error_message'])->toBe('Content validation failed');
});

test('checkMonitor title validation requires exact match and does not accept title string elsewhere in body', function () {
    Http::fake([
        'example.com' => Http::response(
            '<html><title>Other Page</title><body><div>Expected Title</div></body></html>',
            200
        ),
    ]);

    fakeBrowserContentValidation('Other Page', 'Expected Title');

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Expected Title',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('down');
    expect($result['content_valid'])->toBeFalse();
});

test('checkMonitor content validation passes when expected content is substring of body', function () {
    Http::fake([
        'example.com' => Http::response(
            '<html><title>Balbi Nautica - Home</title><body>Questo negozio di Balbi Nautica si trova qui.</body></html>',
            200
        ),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Balbi Nautica - Home',
        'expected_content' => 'Balbi Nautica',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('up');
    expect($result['content_valid'])->toBeTrue();
});

test('checkMonitor returns up when content validation enabled but browser script cannot run', function () {
    Http::fake([
        'example.com' => Http::response(
            '<html><head><title></title></head><body><div id="app"></div></body></html>',
            200
        ),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Expected Title',
        'expected_content' => 'Expected Content',
    ]);

    $service = new MonitorCheckService;

    $originalPath = getenv('PATH');
    putenv('PATH=');
    try {
        $result = $service->checkMonitor($monitor);
        expect($result['status'])->toBe('up');
        expect($result['content_valid'])->toBeTrue();
    } finally {
        putenv('PATH='.$originalPath);
    }
});

test('checkMonitor uses POST method when specified', function () {
    Http::fake([
        'example.com' => Http::response('OK', 200),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'POST',
        'parameters' => ['key' => 'value'],
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    Http::assertSent(function ($request) {
        return $request->method() === 'POST';
    });

    expect($result['status'])->toBe('up');
});

test('checkMonitor includes headers when provided', function () {
    Http::fake([
        'example.com' => Http::response('OK', 200),
    ]);

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'headers' => ['Authorization' => 'Bearer token123'],
    ]);

    $service = new MonitorCheckService;
    $service->checkMonitor($monitor);

    Http::assertSent(function ($request) {
        return $request->hasHeader('Authorization', 'Bearer token123');
    });
});

test('checkMonitor type ip uses ping and returns down for invalid IP', function () {
    $monitor = Monitor::factory()->create([
        'type' => 'ip',
        'url' => 'not-an-ip',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result['status'])->toBe('down');
    expect($result['error_message'])->toBe('Invalid IP address');
    expect($result['status_code'])->toBeNull();
});

test('checkMonitor type ip uses ping and returns up when host responds', function () {
    $monitor = Monitor::factory()->create([
        'type' => 'ip',
        'url' => '127.0.0.1',
    ]);

    $service = new MonitorCheckService;
    $result = $service->checkMonitor($monitor);

    expect($result)->toHaveKeys(['status', 'response_time', 'error_message']);
    expect($result['status'])->toBeIn(['up', 'down']);
    expect($result['response_time'])->toBeInt();
});

test('createCheck creates a monitor check record', function () {
    $monitor = Monitor::factory()->create([
        'type' => 'website',
    ]);
    $service = new MonitorCheckService;

    $checkResult = [
        'status' => 'up',
        'response_time' => 150,
        'status_code' => 200,
        'response_body' => 'OK',
        'error_message' => null,
        'content_valid' => null,
    ];

    $check = $service->createCheck($monitor, $checkResult);

    expect($check)->toBeInstanceOf(MonitorCheck::class);
    expect($check->monitor_id)->toBe($monitor->id);
    expect($check->status)->toBe('up');
    expect($check->response_time)->toBe(150);
    expect($check->status_code)->toBe(200);
});

test('checkMonitor keeps the query string of the URL', function (string $url, array $parameters, string $expected) {
    Http::fake(['*' => Http::response('OK')]);
    $monitor = Monitor::factory()->create(['type' => 'website', 'url' => $url, 'method' => 'GET', 'parameters' => $parameters]);

    app(MonitorCheckService::class)->checkMonitor($monitor);

    Http::assertSent(fn ($request) => $request->url() === $expected);
})->with([
    'no parameters' => ['https://example.com/health?token=abc', [], 'https://example.com/health?token=abc'],
    'added to a query string' => ['https://example.com/health?token=abc', ['page' => '1'], 'https://example.com/health?token=abc&page=1'],
    'without a query string' => ['https://example.com/health', ['page' => '1', 'debug' => ''], 'https://example.com/health?page=1&debug='],
]);

test('createCheck adds to the totals of the day', function () {
    $monitor = Monitor::factory()->create();
    $result = ['response_time' => 100, 'status_code' => 200, 'error_message' => null, 'content_valid' => null];

    foreach (['up', 'up', 'down'] as $status) {
        app(MonitorCheckService::class)->createCheck($monitor, ['status' => $status, ...$result]);
    }

    expect($monitor->dailyStats()->sole()->only(['date', 'checks_count', 'failed_checks_count', 'response_time_total']))
        ->toBe(['date' => now()->toDateString(), 'checks_count' => 3, 'failed_checks_count' => 1, 'response_time_total' => 200]);
});

test('local targets are recognised', function (string $type, string $url, bool $expected) {
    $monitor = Monitor::factory()->make(['type' => $type, 'url' => $url]);

    expect(app(MonitorCheckService::class)->isLocalTarget($monitor))->toBe($expected);
})->with([
    ['ip', '192.168.1.1', true],
    ['ip', '8.8.8.8', false],
    ['website', 'http://localhost:8080', true],
    ['website', 'http://[::1]/', true],
    ['website', 'https://example.com', false],
]);

/**
 * Start a web server on this computer that answers every request with the same page.
 *
 * @return array{InvokedProcess, string} the server and its address
 */
function startLocalWebsite(): array
{
    $port = random_int(20000, 60000);
    $server = Process::start([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', base_path('tests/Fixtures'), base_path('tests/Fixtures/website.php')]);
    $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));

    return [$server, "http://127.0.0.1:{$port}"];
}

test('only administrators learn what a page on the local network contains', function (bool $isAdmin, string $expectedContent, string $status, ?bool $contentValid) {
    Http::allowStrayRequests(['http://127.0.0.1*']);
    [$server, $url] = startLocalWebsite();
    fakeBrowserContentValidation('Local');

    $monitor = Monitor::factory()->create([
        'user_id' => User::factory()->create(['is_admin' => $isAdmin]),
        'type' => 'website',
        'url' => $url,
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_content' => $expectedContent,
    ]);

    expect(app(MonitorCheckService::class)->checkMonitor($monitor))
        ->status->toBe($status)
        ->content_valid->toBe($contentValid);

    $server->stop();
})->with([
    'administrator, right guess' => [true, 'secret', 'up', true],
    'administrator, wrong guess' => [true, 'nothing', 'down', false],
    'other account, right guess' => [false, 'secret', 'up', null],
    'other account, wrong guess' => [false, 'nothing', 'up', null],
]);

test('a page that leads the browser to the local network gives nothing away', function (bool $isAdmin, string $status) {
    Http::fake(['*' => Http::response('<title>Loading</title>')]);
    Process::fake(['*' => Process::result(output: json_encode(['title' => 'Router', 'textContent' => '', 'address' => '192.168.1.1']))]);

    $monitor = Monitor::factory()->create([
        'user_id' => User::factory()->create(['is_admin' => $isAdmin]),
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Something else',
    ]);

    expect(app(MonitorCheckService::class)->checkMonitor($monitor)['status'])->toBe($status);
})->with([
    'administrator' => [true, 'down'],
    'other account' => [false, 'up'],
]);

test('only the first 5 MB of an answer are searched', function () {
    Http::fake(fn () => Http::response('<title>Big</title>'.str_repeat('a', 5 * 1024 * 1024).'the end'));
    fakeBrowserContentValidation('Big');

    $check = fn (string $expectedContent) => app(MonitorCheckService::class)->checkMonitor(Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_content' => $expectedContent,
    ]))['content_valid'];

    expect($check('<title>Big'))->toBeTrue()
        ->and($check('the end'))->toBeFalse();

    Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'node'
        && json_decode($process->command[2], true)['maxLength'] === 5 * 1024 * 1024);
});

test('only the first 5 MB of each answer are stored, redirects included', function () {
    $stored = [];

    Http::fake(function ($request, array $options) use (&$stored) {
        fwrite($options['sink'], str_repeat('a', 6 * 1024 * 1024));
        $stored[] = strlen(stream_get_contents($options['sink'], offset: 0));

        return $request->url() === 'https://example.com'
            ? Http::response('', 302, ['Location' => 'https://example.com/home'])
            : Http::response('Home');
    });

    $monitor = Monitor::factory()->create(['type' => 'website', 'url' => 'https://example.com', 'method' => 'GET']);

    expect(app(MonitorCheckService::class)->checkMonitor($monitor)['status'])->toBe('up')
        ->and($stored)->toBe([5 * 1024 * 1024, 5 * 1024 * 1024]);
});

test('a page that never stops working in the browser is not reported as down', function () {
    Http::fake(['*' => Http::response('<title>Loading</title>')]);
    Process::fake(function (PendingProcess $process) {
        if ($process->command[0] === 'node') {
            $node = new SymfonyProcess(['node']);

            throw new ProcessTimedOutException(new SymfonyTimeoutException($node, SymfonyTimeoutException::TYPE_GENERAL), new ProcessResult($node));
        }

        return Process::result();
    });

    $monitor = Monitor::factory()->create([
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
        'enable_content_validation' => true,
        'expected_title' => 'Ready',
    ]);

    expect(app(MonitorCheckService::class)->checkMonitor($monitor))
        ->status->toBe('up')
        ->error_message->toBeNull();
});
