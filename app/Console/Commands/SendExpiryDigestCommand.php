<?php

namespace App\Console\Commands;

use App\Services\ExpiryDigestService;
use Illuminate\Console\Command;

class SendExpiryDigestCommand extends Command
{
    protected $signature = 'notifications:digest {--force : Send it now, whatever the time and even if it was already sent today}';

    protected $description = 'Send the morning summary of domains and SSL certificates that expire soon';

    /**
     * Execute the console command.
     */
    public function handle(ExpiryDigestService $digest): int
    {
        if (! $this->option('force') && ! $digest->isDue()) {
            $this->info('The daily summary is not due now.');

            return self::SUCCESS;
        }

        $count = $digest->send();

        if ($count === null) {
            $this->error('The daily summary was not sent. Check the Telegram settings.');

            return self::FAILURE;
        }

        $this->info($count === 0 ? 'Nothing expires soon, no message was sent.' : "Daily summary sent with {$count} item(s).");

        return self::SUCCESS;
    }
}
