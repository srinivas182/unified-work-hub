<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A sample group owner for the acceptance workspace (Sprint 57C), so testers can follow the group
 * owner's chapters without the real owner's login. Uses the reserved example.invalid domain, never
 * on production; running it again only resets the password. The password comes from standard input
 * (or UWH_SAMPLE_PASSWORD), never the command line.
 */
final class CreateSampleGroupOwner extends Command
{
    public const EMAIL = 'muzi.sample@example.invalid';

    protected $signature = 'uwh:acceptance-workspace:group-owner {--slug=gatsheni-holdings : The workspace address before the platform domain}';

    protected $description = 'Add the sample group owner (Muzi Sample) to the acceptance workspace (reads the password from standard input; not on production)';

    public function handle(TenantResolver $resolver, TenantContextManager $tenancy, Config $config): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('The sample group owner is never created on production.');

            return self::FAILURE;
        }
        $slug = (string) $this->option('slug');
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $slug) !== 1) {
            $this->error('That workspace address doesn’t look right.');

            return self::FAILURE;
        }
        $fromEnv = getenv('UWH_SAMPLE_PASSWORD');
        $password = is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : rtrim((string) fgets(STDIN), "\r\n");
        if (mb_strlen($password) < 12) {
            $this->error('Give a password of at least 12 characters on standard input.');

            return self::FAILURE;
        }
        $host = $slug.'.'.(string) $config->get('uwh.platform_domain');
        $target = $resolver->resolve($host);
        if ($target === null) {
            $this->error("No workspace answers at {$host}.");

            return self::FAILURE;
        }

        $made = $tenancy->run(new TenantContext($target->groupId), function () use ($password): bool {
            $user = User::query()->where('email', self::EMAIL)->first();
            $new = $user === null;
            if ($user === null) {
                $user = User::query()->forceCreate([
                    'id' => (string) Str::uuid7(),
                    'name' => 'Muzi Sample',
                    'email' => self::EMAIL,
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                ]);
            } else {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save();
            }
            Membership::query()->firstOrCreate(
                ['user_id' => $user->id, 'company_id' => null],
                ['role' => Membership::ROLE_GROUP_OWNER],
            );

            return $new;
        });

        $this->info(($made ? 'Added' : 'Already there; password reset for').' the sample group owner '.self::EMAIL." at {$host}.");

        return self::SUCCESS;
    }
}
