<?php

use App\Models\Setting;
use App\Services\Domain\WhoisClient;
use App\Services\Domain\WhoisParser;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Unit');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Answer WHOIS queries from the given map instead of port 43. Unknown servers cannot be reached.
 *
 * @param  array<string, string>  $answers  answer per server, or per "server query"
 */
function fakeWhois(array $answers = []): void
{
    app()->instance(WhoisClient::class, new class($answers) extends WhoisClient
    {
        /**
         * @param  array<string, string>  $answers
         */
        public function __construct(private array $answers)
        {
            parent::__construct(new WhoisParser);
        }

        protected function query(string $server, string $query): string
        {
            return $this->answers["{$server} {$query}"]
                ?? $this->answers[$server]
                ?? throw new RuntimeException("Could not connect to the WHOIS server {$server}");
        }
    });
}

/**
 * Answer RDAP lookups with the given events and statuses, for every top-level domain listed.
 *
 * @param  array<string, array<string, mixed>|int>  $domains  RDAP answer or HTTP status per domain
 */
function fakeRdap(array $domains): void
{
    $tlds = array_values(array_unique(array_map(fn (string $domain) => Str::afterLast($domain, '.'), array_keys($domains))));

    Http::fake([
        'data.iana.org/rdap/dns.json' => Http::response(['services' => [[$tlds, ['https://rdap.test/']]]]),
        ...collect($domains)->mapWithKeys(fn (array|int $answer, string $domain) => [
            "rdap.test/domain/{$domain}" => is_int($answer) ? Http::response('', $answer) : Http::response($answer),
        ])->all(),
    ]);
}

/**
 * An RDAP answer for a domain that expires at the given date.
 *
 * @param  list<string>  $status
 * @return array<string, mixed>
 */
function rdapAnswer(?string $expiresAt, array $status = ['active']): array
{
    return [
        'objectClassName' => 'domain',
        'status' => $status,
        'events' => [
            ['eventAction' => 'registration', 'eventDate' => '2001-01-01T00:00:00Z'],
            ...($expiresAt === null ? [] : [['eventAction' => 'expiration', 'eventDate' => $expiresAt]]),
        ],
    ];
}

/**
 * Store Telegram credentials.
 */
function configureTelegram(): void
{
    Setting::set('telegram_bot_token', 'test-token');
    Setting::set('telegram_chat_id', 'test-chat-id');
}

/**
 * The texts sent to Telegram so far.
 *
 * @return list<string>
 */
function telegramMessages(): array
{
    return Http::recorded(fn ($request) => str_contains($request->url(), 'api.telegram.org'))
        ->map(fn (array $pair) => $pair[0]['text'])
        ->values()
        ->all();
}

/**
 * Read what a page wrote in the browser console, without the installable app announcing its service worker.
 *
 * @return list<string>
 */
function consoleMessages(AwaitableWebpage|PendingAwaitablePage $page): array
{
    return collect($page->script('window.__pestBrowser.consoleLogs'))
        ->pluck('message')
        ->reject(fn (string $message) => str_starts_with($message, 'Laravel PWA: ServiceWorker registration successful'))
        ->values()
        ->all();
}

/**
 * Start a local HTTPS server that runs for as long as the result is kept. With 0 days its certificate has expired.
 *
 * @return array{InvokedProcess, string, string} the server, its address and the file to trust
 */
function startTlsServer(string $host, int $certificateDays): array
{
    $server = Process::start([PHP_BINARY, __DIR__.'/Fixtures/tls-server.php', $host, (string) $certificateDays]);
    $server->waitUntil(fn (string $type, string $output): bool => str_ends_with($output, ']'));

    return [$server, ...json_decode($server->output())];
}
