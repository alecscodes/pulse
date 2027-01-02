<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SetAdminCommand extends Command
{
    protected $signature = 'user:admin {email : The email address of the account} {--revoke : Remove administrator rights}';

    protected $description = 'Give or remove administrator rights (logs, notifications, registration, banned IPs)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('There is no account with this email address.');

            return self::FAILURE;
        }

        $isAdmin = ! $this->option('revoke');

        if (! $isAdmin && User::where('is_admin', true)->whereKeyNot($user->id)->doesntExist()) {
            $this->error('This is the only administrator. Give the rights to someone else first.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => $isAdmin])->save();

        $this->info($isAdmin ? 'The account is now an administrator.' : 'The account is no longer an administrator.');

        return self::SUCCESS;
    }
}
