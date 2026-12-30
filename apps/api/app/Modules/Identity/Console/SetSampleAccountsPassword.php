<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Gives the sample people from uwh:acceptance-workspace one known password, so testers and the
 * automated checks can sign in. Only accounts on the reserved example.invalid domain are touched
 * (never a real person's), and never on production. The password is read from standard input, so
 * it doesn't show in the process list or shell history (UWH_SAMPLE_PASSWORD works too).
 */
final class SetSampleAccountsPassword extends Command
{
    protected $signature = 'uwh:acceptance-workspace:password';

    protected $description = 'Set one password for the sample acceptance accounts (reads it from standard input; not on production)';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Sample account passwords are never set on production.');

            return self::FAILURE;
        }
        // From UWH_SAMPLE_PASSWORD, or the first line of standard input; never a command-line argument.
        $fromEnv = getenv('UWH_SAMPLE_PASSWORD');
        $password = is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : rtrim((string) fgets(STDIN), "\r\n");
        if (mb_strlen($password) < 12) {
            $this->error('Give a password of at least 12 characters on standard input.');

            return self::FAILURE;
        }
        $count = User::query()->where('email', 'like', '%@example.invalid')
            ->update(['password' => Hash::make($password), 'remember_token' => null]);
        $this->info("{$count} sample accounts now use the new password.");

        return self::SUCCESS;
    }
}
