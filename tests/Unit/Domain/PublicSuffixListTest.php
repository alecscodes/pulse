<?php

use App\Services\Domain\PublicSuffixList;

test('it finds the registrable domain', function (string $host, ?string $expected) {
    expect((new PublicSuffixList)->registrableDomain($host))->toBe($expected);
})->with([
    'plain' => ['example.com', 'example.com'],
    'subdomain' => ['www.shop.example.com', 'example.com'],
    'upper case and trailing dot' => ['WWW.Example.COM.', 'example.com'],
    'two level suffix' => ['www.example.co.uk', 'example.co.uk'],
    'romanian two level suffix' => ['blog.example.com.ro', 'example.com.ro'],
    'wildcard suffix' => ['www.example.foo.ck', 'example.foo.ck'],
    'exception to a wildcard' => ['www.ck', 'www.ck'],
    'hosting platforms are ordinary domains' => ['alecs.github.io', 'github.io'],
    'internationalised domain' => ['www.münchen.de', 'xn--mnchen-3ya.de'],
    'internationalised suffix' => ['example.рф', 'example.xn--p1ai'],
    'a suffix by itself' => ['co.uk', null],
    'ip address' => ['192.168.1.1', null],
    'ipv6 address' => ['[2001:db8::1]', null],
    'localhost' => ['localhost', null],
    'internal name' => ['nas.local', null],
]);
