<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Events\DemoKept;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountAlreadyExists;
use App\Modules\Identity\Notifications\ConfirmKeepHub;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * Keeping a demo hub (Sprint 30A): the visitor adds their name, email and a
 * password; once the email is confirmed the hub is theirs. Never says whether
 * the address already has an account.
 */
final readonly class KeepDemo
{
    private const TTL_SECONDS = 86400;

    public function __construct(private Cache $cache, private UserDirectory $users, private Organisations $organisations) {}

    public function start(User $user, string $name, string $email, string $password): void
    {
        if (! SignUpService::isDemo($user->email)) {
            throw new ProblemException(409, 'not-demo', 'Already yours', 'This hub is already yours.');
        }
        $email = mb_strtolower(trim($email));
        $host = $this->organisations->currentGroup()->primaryHost ?? WebUrl::sharedHost();
        if ($this->users->emailTaken($email)) {
            Notification::route('mail', $email)->notify(new AccountAlreadyExists([WebUrl::to(WebUrl::sharedHost(), 'find-workspace')]));

            return;
        }
        $token = SecretToken::generate();
        $this->cache->put($this->key($token), ['user' => $user->id, 'group' => $this->organisations->currentGroup()?->id, 'name' => $name, 'email' => $email,
            'password' => Hash::make($password)], self::TTL_SECONDS);
        Notification::route('mail', $email)->notify(new ConfirmKeepHub(WebUrl::to($host, 'keep', ['token' => $token])));
    }

    public function confirm(User $user, string $token): void
    {
        $pending = $this->cache->get($this->key($token));
        if (! is_array($pending) || $pending['user'] !== $user->id || $pending['group'] !== $this->organisations->currentGroup()?->id) {
            throw new ProblemException(422, 'keep-failed', 'That didn’t work', 'The link is wrong or has expired. Add your email again to get a new one.');
        }
        DB::transaction(function () use ($user, $pending, $token): void {
            if ($this->users->emailTaken((string) $pending['email'])) {
                throw new ProblemException(422, 'keep-failed', 'That didn’t work', 'The link is wrong or has expired. Add your email again to get a new one.');
            }
            $user->forceFill(['name' => (string) $pending['name'], 'email' => (string) $pending['email'], 'email_verified_at' => now()])->save();
            // Already hashed when the request was stored; never re-hash.
            $user->forceFill(['password' => (string) $pending['password']])->saveQuietly();
            $this->cache->forget($this->key($token));
            event(new DemoKept((string) $pending['group'], $user->id));
        });
    }

    private function key(string $token): string
    {
        return 'keep-demo:'.SecretToken::hash($token);
    }
}
