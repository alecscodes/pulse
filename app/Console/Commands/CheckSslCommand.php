<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Services\SslCheckService;
use Illuminate\Console\Command;
use Throwable;

class CheckSslCommand extends Command
{
    protected $signature = 'ssl:check';

    protected $description = 'Refresh the SSL certificate details of all active HTTPS monitors';

    /**
     * Execute the console command.
     */
    public function handle(SslCheckService $certificates): int
    {
        $monitors = Monitor::active()->whereLike('url', 'https://%')->get();

        if ($monitors->isEmpty()) {
            $this->info('No active HTTPS monitors found.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($monitors as $monitor) {
            try {
                $result = $certificates->refresh($monitor);
                $rows[] = [$monitor->url, $result->status->value, $monitor->ssl_expires_at?->toDateString() ?? '-', $result->error ?? ''];
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->table(['URL', 'Status', 'Expires', 'Error'], $rows);

        return self::SUCCESS;
    }
}
