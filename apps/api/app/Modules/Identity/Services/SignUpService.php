<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\SignUpResult;
use App\Modules\Identity\Jobs\SyncPersonToDirectory;
use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\SignUpRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountAlreadyExists;
use App\Modules\Identity\Notifications\ConfirmSignUp;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Data\GroupSummary;
use App\Modules\Organisation\Data\NewGroup;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * Sign-up in two steps, so nothing is created for an address its owner
 * hasn't confirmed, and the sign-up page never reveals which addresses are
 * already registered:
 *
 * 1. request(): store the details and email a link and a 6-digit code.
 * 2. confirm(): create the group, first company, web address, account and
 *    owner membership together, and return a handoff code for the new address.
 */
final readonly class SignUpService
{
    private const MAX_CODE_ATTEMPTS = 5;

    public function __construct(
        private Organisations $organisations,
        private UserDirectory $users,
        private HandoffService $handoffs,
    ) {}

    public function request(string $name, string $email, string $password, string $companyName): void
    {
        $email = mb_strtolower(trim($email));

        if ($this->users->emailTaken($email)) {
            Notification::route('mail', $email)->notify(new AccountAlreadyExists([WebUrl::to(WebUrl::sharedHost(), 'find-workspace')]));

            return;
        }

        $token = SecretToken::generate();
        $code = SecretToken::code();

        DB::transaction(function () use ($name, $email, $password, $companyName, $token, $code): void {
            SignUpRequest::query()->where('email', $email)->whereNull('completed_at')->delete();
            SignUpRequest::create([
                'email' => $email,
                'name' => $name,
                'company_name' => $companyName,
                'password_hash' => Hash::make($password),
                'token_hash' => SecretToken::hash($token),
                'code_hash' => SecretToken::hash($code),
                'expires_at' => now()->addDay(),
            ]);
        });

        Notification::route('mail', $email)->notify(
            new ConfirmSignUp(WebUrl::to(WebUrl::sharedHost(), 'sign-up/confirm', ['token' => $token]), $code),
        );
    }

    /** Confirms with the link's token. */
    public function confirmWithToken(string $token): ?SignUpResult
    {
        $request = SignUpRequest::query()->where('token_hash', SecretToken::hash($token))->first();

        return $request !== null ? $this->complete($request) : null;
    }

    /** Confirms with the emailed 6-digit code (mobile). Five wrong codes end the request. */
    public function confirmWithCode(string $email, string $code): ?SignUpResult
    {
        $request = SignUpRequest::query()
            ->where('email', mb_strtolower(trim($email)))
            ->whereNull('completed_at')
            ->latest()
            ->first();

        if ($request === null || $request->code_attempts >= self::MAX_CODE_ATTEMPTS) {
            return null;
        }

        if (! hash_equals($request->code_hash, SecretToken::hash(trim($code)))) {
            $request->increment('code_attempts');

            return null;
        }

        return $this->complete($request);
    }

    private function complete(SignUpRequest $request): ?SignUpResult
    {
        if ($request->completed_at !== null || $request->expires_at->isPast() || $this->users->emailTaken($request->email)) {
            return null;
        }

        return $this->organisations->createGroup(
            new NewGroup($request->company_name, $request->company_name),
            function (GroupSummary $group) use ($request): SignUpResult {
                // Two clicks on the same link must not create two workspaces.
                $locked = SignUpRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                if ($locked === null || $locked->completed_at !== null) {
                    throw new ProblemException(410, 'sign-up-used', 'Already confirmed', 'This sign-up has already been confirmed. Sign in to your workspace.');
                }

                $user = new User([
                    'name' => $request->name,
                    'email' => $request->email,
                    'email_verified_at' => now(),
                ]);
                // Already hashed when the request was stored; never re-hash.
                $user->forceFill(['password' => $request->password_hash]);
                $user->saveQuietly();

                Membership::create([
                    'user_id' => $user->id,
                    'company_id' => null,
                    'role' => Membership::ROLE_GROUP_OWNER,
                    'status' => 'active',
                ]);
                GroupPolicy::create(['require_two_factor' => false]);

                $request->forceFill(['completed_at' => now()])->save();
                SyncPersonToDirectory::dispatch($group->id, [$request->email])->afterCommit();

                return new SignUpResult($user, $group, $this->handoffs->create($user, $group->id));
            },
        );
    }
}
