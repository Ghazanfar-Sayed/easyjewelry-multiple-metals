<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Console\Command;

/**
 * Emergency: switch a user's two-factor authentication off from the server shell, for when the
 * only admin lost their phone and cannot reach Users > Reset 2FA. Same as that action
 * (App\Support\TwoFactor::reset()): the next sign-in is password only, then setup if required.
 */
class TwoFactorReset extends Command
{
    protected $signature = 'ej:2fa-reset {email : useremail of the account}';

    protected $description = 'Switch off two-factor authentication for one user (lost phone)';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('useremail', $email)->first();

        if (! $user) {
            $this->error('User not found: '.$email);

            return self::FAILURE;
        }

        TwoFactor::reset($user);

        $this->info('Two-factor authentication is off for '.$user->username.' ('.$email.').');

        return self::SUCCESS;
    }
}
