<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\SignUpResult;
use App\Modules\Identity\Events\WorkspaceSignedUp;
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
use App\Support\Identifiers\Identifier;
use App\Support\Security\DisposableEmail;
use App\Support\Security\Lookalike;
use App\Support\Security\ReservedAddressGuard;
use App\Support\Security\TestTwoFactorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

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

    /**
     * Starts a sign-up and emails the link. On a test server, for a made-up address (which is never
     * emailed, ADR-0166), the link is returned instead so testers can carry on; otherwise null.
     */
    public function request(string $name, string $email, string $password, string $companyName, ?string $description = null, ?string $phone = null, ?string $referral = null): ?string
    {
        // Sprint 52 (ADR-0145): before the doors open (or while HQ has closed them), everyone gets the same answer.
        if (config('uwh.sign_up.mode') === 'waitlist') {
            throw new ProblemException(409, 'sign-ups-waitlist', 'Opening soon', 'We’re not taking new sign-ups just yet. WhatsApp us and we’ll set you up, or try again soon.');
        }
        $referral = self::referral($referral);
        $email = mb_strtolower(trim($email));
        self::assertAllowed($email, $companyName);
        $description = self::clean($description);
        $phone = $phone !== null && trim($phone) !== '' ? Identifier::normalisePhone($phone) : null;

        if ($this->users->emailTaken($email)) {
            Notification::route('mail', $email)->notify(new AccountAlreadyExists([WebUrl::to(WebUrl::sharedHost(), 'find-workspace')]));

            return null;
        }

        $token = SecretToken::generate();
        $code = SecretToken::code();

        DB::transaction(function () use ($name, $email, $password, $companyName, $description, $phone, $token, $code, $referral): void {
            SignUpRequest::query()->where('email', $email)->whereNull('completed_at')->delete();
            SignUpRequest::create([
                'email' => $email,
                'name' => $name,
                'company_name' => $companyName,
                'description' => $description,
                'phone' => $phone,
                'password_hash' => Hash::make($password),
                'token_hash' => SecretToken::hash($token),
                'code_hash' => SecretToken::hash($code),
                'expires_at' => now()->addDay(),
                'referral_code' => $referral,
            ]);
        });

        $link = WebUrl::to(WebUrl::sharedHost(), 'sign-up/confirm', ['token' => $token]);
        Notification::route('mail', $email)->notify(new ConfirmSignUp($link, $code));

        return TestTwoFactorCode::active() && ReservedAddressGuard::reserved($email) ? $link : null;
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

    /**
     * Google has confirmed the address (Sprint 29B): create the workspace
     * straight away. Null when the address already has an account; the
     * caller then answers the same way as for a new one.
     *
     * @param  'google'|'microsoft'  $method
     */
    public function createConfirmed(string $name, string $email, string $companyName, ?string $description, string $method, ?string $referral = null): ?SignUpResult
    {
        $email = mb_strtolower(trim($email));
        self::assertAllowed($email, $companyName);
        if ($this->users->emailTaken($email)) {
            Notification::route('mail', $email)->notify(new AccountAlreadyExists([WebUrl::to(WebUrl::sharedHost(), 'find-workspace')]));

            return null;
        }

        // No password yet: they sign in with the same account, or set one with "Forgot password".
        return $this->createWorkspace($name, $email, Hash::make(SecretToken::generate()), $companyName, self::clean($description), null, $method, null, self::referral($referral));
    }

    /** Demo hubs (Sprint 30A) sign in as this until someone keeps theirs. */
    public const DEMO_DOMAIN = 'demo.invalid';

    /**
     * "Build my hub" from the website (Sprint 30A): a real workspace with no
     * email yet, built from the visitor's words. Kept by adding an email and
     * password; otherwise paused after three days.
     */
    public function createDemo(string $companyName, ?string $description): SignUpResult
    {
        self::assertAllowed(null, $companyName);
        $email = 'demo-'.bin2hex(random_bytes(12)).'@'.self::DEMO_DOMAIN;

        return $this->createWorkspace('You', $email, Hash::make(SecretToken::generate()), $companyName, self::clean($description), null, 'demo', null);
    }

    /** A partner's referral code, upper-cased, or null when it doesn't look like one (Sprint 46A). */
    public static function referral(?string $code): ?string
    {
        $code = $code !== null ? strtoupper(trim($code)) : '';

        return preg_match('/^[A-Z0-9-]{4,16}$/', $code) === 1 ? $code : null;
    }

    /**
     * Sprint 54B (ADR-0152): no throwaway email addresses, and no workspace
     * named like a bank, a government body or a big brand. Those are set up by
     * us after a check, so the platform can't be used to phish in their name.
     */
    public static function assertAllowed(?string $email, string $companyName): void
    {
        if ($email !== null && DisposableEmail::is($email)) {
            throw ValidationException::withMessages(['email' => 'Please use an email address you’ll keep. We send your account details there.']);
        }
        $looksLike = Lookalike::name($companyName);
        if ($looksLike !== null) {
            throw ValidationException::withMessages(['company_name' => "This name looks like {$looksLike}, so we can’t create it here. If you’re from {$looksLike}, WhatsApp us and we’ll set you up after a quick check."]);
        }
    }

    public static function isDemo(?string $email): bool
    {
        return $email !== null && str_ends_with(mb_strtolower($email), '@'.self::DEMO_DOMAIN);
    }

    private function complete(SignUpRequest $request): ?SignUpResult
    {
        if ($request->completed_at !== null || $request->expires_at->isPast() || $this->users->emailTaken($request->email)) {
            return null;
        }

        return $this->createWorkspace($request->name, $request->email, $request->password_hash, $request->company_name, $request->description, $request->phone, 'email', $request, $request->referral_code);
    }

    /** @param  'email'|'google'|'microsoft'|'demo'  $method */
    private function createWorkspace(string $name, string $email, string $passwordHash, string $companyName, ?string $description, ?string $phone, string $method, ?SignUpRequest $request, ?string $referral = null): SignUpResult
    {
        return $this->organisations->createGroup(
            new NewGroup($companyName, $companyName, referralCode: $referral),
            function (GroupSummary $group) use ($name, $email, $passwordHash, $description, $phone, $method, $request): SignUpResult {
                if ($request !== null) {
                    // Two clicks on the same link must not create two workspaces.
                    $locked = SignUpRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                    if ($locked === null || $locked->completed_at !== null) {
                        throw new ProblemException(410, 'sign-up-used', 'Already confirmed', 'This sign-up has already been confirmed. Sign in to your workspace.');
                    }
                }

                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'email_verified_at' => now(),
                ]);
                // Already hashed; never re-hash.
                $user->forceFill(['password' => $passwordHash]);
                $user->saveQuietly();

                Membership::create([
                    'user_id' => $user->id,
                    'company_id' => null,
                    'role' => Membership::ROLE_GROUP_OWNER,
                    'status' => 'active',
                ]);
                GroupPolicy::create(['require_two_factor' => false]);

                $request?->forceFill(['completed_at' => now()])->save();
                event(new WorkspaceSignedUp($group->id, $user->id, $description, $phone, $method));
                SyncPersonToDirectory::dispatch($group->id, [$email])->afterCommit();

                return new SignUpResult($user, $group, $this->handoffs->create($user, $group->id));
            },
        );
    }

    private static function clean(?string $description): ?string
    {
        $description = $description !== null ? trim($description) : '';

        return $description !== '' ? mb_substr($description, 0, 600) : null;
    }
}
