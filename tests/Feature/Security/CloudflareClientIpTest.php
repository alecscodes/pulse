<?php

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_client-ip', fn (Request $request) => $request->ip());
});

test('client IP comes from CF-Connecting-IP behind Traefik', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
        ->withHeaders(['CF-Connecting-IP' => '203.0.113.9', 'X-Forwarded-For' => '172.64.0.1'])
        ->get('/_client-ip')
        ->assertSeeText('203.0.113.9');
});

test('client IP falls back to X-Forwarded-For without Cloudflare', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
        ->withHeaders(['X-Forwarded-For' => '192.168.1.10'])
        ->get('/_client-ip')
        ->assertSeeText('192.168.1.10');
});

test('CF-Connecting-IP is ignored when the request did not come through Cloudflare', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.80'])
        ->withHeaders(['CF-Connecting-IP' => '198.51.100.1'])
        ->get('/_client-ip')
        ->assertSeeText('203.0.113.80');
});

test('more proxies can be trusted from the environment', function () {
    TrustProxies::at(['203.0.113.80']);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.80'])
        ->withHeaders(['X-Forwarded-For' => '198.51.100.1'])
        ->get('/_client-ip')
        ->assertSeeText('198.51.100.1');
});
