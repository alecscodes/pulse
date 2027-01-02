<?php

use App\Enums\DomainStatus;
use App\Services\Domain\WhoisParser;

test('it reads the expiration date of each registry format', function (string $line, string $expected) {
    $result = (new WhoisParser)->parse("Domain Name: example.test\nCreation Date: 2001-05-06\n{$line}\n", 'example.test', 'whois.test');

    expect($result->status)->toBe(DomainStatus::Registered)
        ->and($result->expiresAt->toDateString())->toBe($expected);
})->with([
    'gTLD' => ['Registry Expiry Date: 2027-02-14T04:00:00Z', '2027-02-14'],
    '.ro' => ['  Expires On: 2027-02-14', '2027-02-14'],
    '.it' => ['Expire Date:       2027-02-14', '2027-02-14'],
    '.uk' => ['        Expiry date:  14-Feb-2027', '2027-02-14'],
    '.ru' => ['paid-till:     2027-02-14T21:00:00Z', '2027-02-14'],
    '.pl' => ['renewal date:          2027.02.14 12:00:00', '2027-02-14'],
    '.br' => ['expires:     20270214', '2027-02-14'],
    '.cz' => ['expire:       14.02.2027', '2027-02-14'],
    '.fi' => ['expires............: 14.2.2027 12:00:00', '2027-02-14'],
    '.jp' => ['[有効期限] 2027/02/14'."\n".'[Expires on]                    2027/02/14', '2027-02-14'],
    '.co.jp' => ['[State]                         Connected (2027/02/14)', '2027-02-14'],
    '.kr' => ['Expiration Date             : 2027. 02. 14.', '2027-02-14'],
    '.tr' => ['Expires on..............: 2027-Feb-14.', '2027-02-14'],
    '.sk' => ['Valid Until:                  2027-02-14', '2027-02-14'],
    '.kz style' => ['Expiration date: Sun Feb 14 10:00:00 UTC 2027', '2027-02-14'],
    '.dk' => ['Expires:              2027-02-14', '2027-02-14'],
    'day over 12 second' => ['Expiration Date: 02/14/2027', '2027-02-14'],
    'month name' => ['Expiration Date: February 14, 2027', '2027-02-14'],
]);

test('the registry date wins over the registrar date', function () {
    $result = (new WhoisParser)->parse(<<<'WHOIS'
        Domain Name: EXAMPLE.TEST
        Registrar Registration Expiration Date: 2026-01-01T00:00:00Z
        Registry Expiry Date: 2027-02-14T00:00:00Z
        WHOIS, 'example.test', 'whois.test');

    expect($result->expiresAt->toDateString())->toBe('2027-02-14');
});

test('legal notices are not mistaken for a date', function () {
    $result = (new WhoisParser)->parse(<<<'WHOIS'
        Domain: example.test
        Status: active
        % Expiration date: 2020-01-01 of this notice
        NOTICE: The expiration date displayed in this record is the date the
        registrar's sponsorship expires, see 2020-01-01.
        WHOIS, 'example.test', 'whois.test');

    expect($result->status)->toBe(DomainStatus::NotPublished)
        ->and($result->expiresAt)->toBeNull();
});

test('it tells the possible answers apart', function (string $answer, DomainStatus $expected) {
    expect((new WhoisParser)->parse($answer, 'example.test', 'whois.test')->status)->toBe($expected);
})->with([
    'free' => ["Domain: example.test\nStatus: free", DomainStatus::NotRegistered],
    'no match' => ['No match for "EXAMPLE.TEST".', DomainStatus::NotRegistered],
    'date not published' => ["Domain: example.test\nStatus: connect", DomainStatus::NotPublished],
    'rate limited' => ['Error: query limit exceeded, try again later', DomainStatus::Failed],
    'gibberish' => ['Hello', DomainStatus::Failed],
    'unpaid, waiting to be deleted' => ["Domain Name: example.test\nRegistry Expiry Date: 2099-01-01\nDomain Status: redemptionPeriod https://icann.org/epp#redemptionPeriod", DomainStatus::Expired],
]);

test('it rejects dates that do not exist', function () {
    expect((new WhoisParser)->parseDate('2027-02-31'))->toBeNull()
        ->and((new WhoisParser)->parseDate('not a date'))->toBeNull();
});

test('a .it domain that the registry renewed is good for another year, even while the old date is shown', function (string $status, string $today, DomainStatus $expectedStatus, string $expectedDate) {
    $this->travelTo($today);

    $result = (new WhoisParser)->parse(<<<WHOIS
        Domain:             example.it
        Status:             {$status}
        Signed:             yes
        Created:            2005-12-29 00:00:00
        Last Update:        2026-12-30 00:32:18
        Expire Date:        2026-12-29
        WHOIS, 'example.it', 'whois.nic.it');

    expect($result->status)->toBe($expectedStatus)
        ->and($result->expiresAt->toDateString())->toBe($expectedDate);
})->with([
    'before the date' => ['ok', '2026-12-28 09:00', DomainStatus::Registered, '2026-12-29'],
    'renewed' => ['ok / autoRenewPeriod', '2027-01-02 09:00', DomainStatus::Registered, '2027-12-29'],
    'renewed, with a transfer lock' => ['clientTransferProhibited / autoRenewPeriod', '2027-01-02 09:00', DomainStatus::Registered, '2027-12-29'],
    'past its date and not renewed' => ['inactive / noRegistrar', '2027-01-02 09:00', DomainStatus::Registered, '2026-12-29'],
    'given up' => ['pendingDelete / redemptionPeriod', '2027-01-02 09:00', DomainStatus::Expired, '2026-12-29'],
]);
