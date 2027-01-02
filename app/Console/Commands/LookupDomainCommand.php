<?php

namespace App\Console\Commands;

use App\Services\DomainExpirationService;
use Illuminate\Console\Command;

class LookupDomainCommand extends Command
{
    protected $signature = 'domain:lookup {domain* : One or more domains or URLs}';

    protected $description = 'Show when a domain expires according to its registry, without saving anything';

    /**
     * Execute the console command.
     */
    public function handle(DomainExpirationService $domains): int
    {
        $rows = [];

        foreach ($this->argument('domain') as $input) {
            $domain = $domains->registrableDomain($input);

            if ($domain === null) {
                $rows[] = [$input, 'not_applicable', '-', '-', '-', 'No registrable domain'];

                continue;
            }

            $result = $domains->lookup($domain);

            $rows[] = [
                $domain,
                $result->status->value,
                $result->expiresAt?->toDateString() ?? '-',
                $result->source ?? '-',
                $result->server ?? '-',
                $result->error ?? '',
            ];
        }

        $this->table(['Domain', 'Status', 'Expires', 'Source', 'Server', 'Error'], $rows);

        return self::SUCCESS;
    }
}
