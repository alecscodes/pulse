<?php

use Illuminate\Support\Facades\Process;

it('returns no more of a page than it is asked for', function () {
    $port = random_int(20000, 60000);
    $server = Process::start([PHP_BINARY, '-S', "127.0.0.1:{$port}", base_path('tests/Fixtures/website.php')]);
    $server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));

    $result = Process::path(base_path())->run([
        'node',
        'scripts/validate-spa-content.js',
        json_encode(['url' => "http://127.0.0.1:{$port}", 'maxLength' => 3]),
    ]);

    expect(json_decode($result->output(), true))->toBe(['title' => 'Loc', 'textContent' => 'sec', 'address' => '127.0.0.1']);

    $server->stop();
});
