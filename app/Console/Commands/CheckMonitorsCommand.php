<?php

namespace App\Console\Commands;

use App\Services\MonitorStatusService;
use Illuminate\Console\Command;

class CheckMonitorsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'monitors:check';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Queue a check for every active monitor that is due';

    /**
     * Execute the console command.
     */
    public function handle(MonitorStatusService $statusService): int
    {
        $count = $statusService->dispatchDueChecks();

        $this->info("Queued {$count} monitor check(s).");

        return Command::SUCCESS;
    }
}
