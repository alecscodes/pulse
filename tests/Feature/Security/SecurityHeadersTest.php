<?php

test('every response tells browsers how to protect the visitor', function (string $path, int $status) {
    $this->get($path)
        ->assertStatus($status)
        ->assertHeader('Content-Security-Policy', "base-uri 'self'; form-action 'self'; frame-ancestors 'self'; object-src 'none'")
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
})->with([
    'a page' => ['/login', 200],
    'a page that does not exist' => ['/nothing-here', 404],
    'the health check' => ['/up', 200],
]);

test('the session cookie is only sent over https when the site uses https', function (array $headers, bool $isSecure) {
    $response = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])->withHeaders($headers)->get('/login');

    expect($response->getCookie(config('session.cookie'), decrypt: false)->isSecure())->toBe($isSecure)
        ->and($response->getCookie(config('session.cookie'), decrypt: false)->isHttpOnly())->toBeTrue();
})->with([
    'https at the reverse proxy' => [['X-Forwarded-Proto' => 'https'], true],
    'plain http' => [[], false],
]);
