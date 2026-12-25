<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use App\Support\OAuth\OAuthRelay;
use App\Support\OAuth\OAuthTokens;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sign in with Google or Microsoft (ADR-0039), using OpenID Connect.
 *
 * - Microsoft accounts are matched only by the account a person connected
 *   while signed in (tenant id + object id), never by email: Microsoft lets
 *   organisations set unverified email addresses.
 * - Google accounts may also match by email the first time, when Google says
 *   the address is verified and ours is confirmed too; the account is then
 *   connected for next time.
 * - Every sign-in still checks membership of this workspace and then goes
 *   through the usual two-step sign-in, via a single-use handoff code.
 * - Failures never say whether an account exists.
 */
final readonly class SocialSignIn
{
    public const PROVIDERS = ['google', 'microsoft'];

    private const TTL_SECONDS = 600;

    public function __construct(
        private Cache $cache,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private MembershipContext $memberships,
        private HandoffService $handoffs,
        private AuditTrail $audit,
    ) {}

    /**
     * Providers people can use in this workspace.
     *
     * @return list<string>
     */
    public function available(string $groupId): array
    {
        $ready = array_values(array_filter(self::PROVIDERS, fn (string $p): bool => $this->clientId($p) !== '' && $this->clientSecret($p) !== ''));
        if (FeatureFlags::activeForGroup(FeatureFlags::SOCIAL_SIGN_IN, $groupId)) {
            return $ready;
        }

        // Someone here signed up with Google (Sprint 29B): that way stays open for them.
        $used = SocialAccount::query()->whereIn('user_id', Membership::query()->select('user_id'))->distinct()->pluck('provider')->all();

        return array_values(array_intersect($ready, $used));
    }

    /**
     * The provider's sign-in page for this person.
     *
     * @param  'sign-in'|'link'  $mode
     * @param  'web'|'phone'  $client
     */
    public function start(string $provider, string $mode, string $client, ?string $userId): string
    {
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        if (! in_array($provider, $this->available($group->id), true)) {
            throw new ProblemException(422, 'provider-unavailable', 'Not available yet', 'Signing in this way isn’t switched on for this workspace yet.');
        }

        $token = Str::random(40);
        $nonce = Str::random(32);
        $this->cache->put($this->key($token), [
            'group' => $group->id,
            'provider' => $provider,
            'mode' => $mode,
            'client' => $client,
            'user' => $userId,
            'nonce' => $nonce,
        ], self::TTL_SECONDS);

        $query = [
            'client_id' => $this->clientId($provider),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => "{$group->slug}~{$token}",
            'nonce' => $nonce,
            'prompt' => 'select_account',
        ];

        return $this->authorizeUrl($provider).'?'.http_build_query($query);
    }

    /**
     * Where the shared relay sends the browser: the workspace that started.
     *
     * @param  array<array-key, mixed>  $query
     */
    public static function relayTarget(string $state, array $query): ?string
    {
        // "app" is reserved: a sign-up, which has no workspace yet (Sprint 29B).
        return OAuthRelay::target($state, $query, str_starts_with($state, 'app~') ? 'auth/social/sign-up/callback' : 'auth/social/callback');
    }

    /**
     * Providers people can sign up with: quick sign-up switched on in HQ and the keys set.
     *
     * @return list<string>
     */
    public function signUpProviders(): array
    {
        if (config('uwh.sign_up.trial') !== 'on') {
            return [];
        }

        return array_values(array_filter(self::PROVIDERS, fn (string $p): bool => $this->clientId($p) !== '' && $this->clientSecret($p) !== ''));
    }

    /** Starts signing up with Google or Microsoft; the business details wait in the cache. */
    public function startSignUp(string $provider, string $companyName, ?string $description, ?string $referral = null): string
    {
        if (! in_array($provider, $this->signUpProviders(), true)) {
            throw new ProblemException(422, 'provider-unavailable', 'Not available yet', 'Signing up this way isn’t switched on yet. Use your email address instead.');
        }
        $token = Str::random(40);
        $nonce = Str::random(32);
        $this->cache->put($this->key($token), [
            'group' => null, 'provider' => $provider, 'mode' => 'sign-up', 'client' => 'web', 'user' => null, 'nonce' => $nonce,
            'company_name' => $companyName, 'description' => $description, 'referral' => SignUpService::referral($referral),
        ], self::TTL_SECONDS);

        return $this->authorizeUrl($provider).'?'.http_build_query([
            'client_id' => $this->clientId($provider), 'redirect_uri' => $this->redirectUri(), 'response_type' => 'code',
            'scope' => 'openid email profile', 'state' => "app~{$token}", 'nonce' => $nonce, 'prompt' => 'select_account',
        ]);
    }

    /**
     * Back from Google or Microsoft with a sign-up. Google has verified the
     * address, so the workspace is made at once and the account connected.
     * Microsoft lets organisations set addresses nobody verified, so we email
     * the usual confirmation link first. Returns where to send the browser.
     */
    public function finishSignUp(string $state, ?string $code, ?string $error, SignUpService $signUps): string
    {
        $back = static fn (string $result): string => WebUrl::to(WebUrl::sharedHost(), 'sign-up', ['social' => $result]);
        $token = explode('~', $state, 2)[1] ?? '';
        $pending = $token !== '' ? $this->cache->pull($this->key($token)) : null;
        if (! is_array($pending) || ($pending['mode'] ?? null) !== 'sign-up') {
            return $back('expired');
        }
        if ($error !== null || $code === null) {
            return $back('cancelled');
        }
        $provider = (string) $pending['provider'];
        try {
            $claims = OAuthTokens::exchangeForIdToken($this->tokenUrl($provider), $this->clientId($provider), $this->clientSecret($provider),
                $this->redirectUri(), $code, (string) $pending['nonce']);
        } catch (\RuntimeException) {
            return $back('failed');
        }
        $subject = self::subject($provider, $claims);
        $email = is_string($claims['email'] ?? null) ? mb_strtolower($claims['email']) : (is_string($claims['preferred_username'] ?? null) ? mb_strtolower($claims['preferred_username']) : null);
        if ($subject === null || $email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $back('failed');
        }
        $name = is_string($claims['name'] ?? null) && trim($claims['name']) !== '' ? mb_substr(trim($claims['name']), 0, 120) : explode('@', $email)[0];
        $company = (string) $pending['company_name'];
        $description = is_string($pending['description'] ?? null) ? $pending['description'] : null;

        if ($provider !== 'google' || ($claims['email_verified'] ?? false) !== true) {
            $signUps->request($name, $email, SecretToken::generate(), $company, $description, null, is_string($pending['referral'] ?? null) ? $pending['referral'] : null);

            return $back('check-email');
        }

        $result = $signUps->createConfirmed($name, $email, $company, $description, 'google', is_string($pending['referral'] ?? null) ? $pending['referral'] : null);
        if ($result === null) {
            return $back('check-email');
        }
        SocialAccount::query()->updateOrCreate(['user_id' => $result->user->id, 'provider' => $provider], ['subject' => $subject, 'email' => $email, 'last_used_at' => now()]);

        return WebUrl::to($result->group->primaryHost, 'sign-in/continue', ['code' => $result->handoffCode]);
    }

    /**
     * Finishes signing in (or connecting an account). Returns where to send the browser next.
     */
    public function finish(string $host, string $state, ?string $code, ?string $error): string
    {
        $token = explode('~', $state, 2)[1] ?? '';
        $pending = $token !== '' ? $this->cache->pull($this->key($token)) : null;
        $context = $this->tenancy->current();
        if (! is_array($pending) || $context === null || $pending['group'] !== $context->groupId) {
            return WebUrl::to($host, 'sign-in', ['social' => 'expired']);
        }
        $client = $pending['client'] === 'phone' ? 'phone' : 'web';
        $linking = $pending['mode'] === 'link';
        $back = fn (string $result): string => $linking
            ? WebUrl::to($host, 'settings/security', ['connect' => $result])
            : $this->failed($host, $client, $result);

        if ($error !== null || $code === null) {
            return $back('cancelled');
        }

        $provider = (string) $pending['provider'];
        try {
            $claims = OAuthTokens::exchangeForIdToken($this->tokenUrl($provider), $this->clientId($provider), $this->clientSecret($provider),
                $this->redirectUri(), $code, (string) $pending['nonce']);
        } catch (\RuntimeException) {
            return $back('failed');
        }
        $subject = self::subject($provider, $claims);
        if ($subject === null) {
            return $back('failed');
        }
        $email = is_string($claims['email'] ?? null) ? mb_strtolower($claims['email']) : null;

        if ($linking) {
            return $this->link(is_string($pending['user']) ? $pending['user'] : '', $provider, $subject, $email)
                ? WebUrl::to($host, 'settings/security', ['connect' => 'done'])
                : $back('taken');
        }

        $user = $this->match($provider, $subject, $email, ($claims['email_verified'] ?? false) === true);
        if ($user === null || ! $this->memberships->isMember($user->id)) {
            return $back('no-match');
        }
        if (app(SingleSignOn::class)->blocks($user)) {
            return $back('use-company-sign-in');
        }

        $this->audit->record('identity.sign_in.social', 'person', $user->id, changes: ['provider' => $provider], actorId: $user->id, actorName: $user->name);
        $handoff = $this->handoffs->create($user, $context->groupId);

        return $client === 'phone'
            ? config('uwh.identity.phone_scheme').'://sign-in?'.http_build_query(['code' => $handoff, 'host' => $host])
            : WebUrl::to($host, 'sign-in/continue', ['code' => $handoff]);
    }

    /**
     * Accounts this person has connected.
     *
     * @return list<array{provider: string, email: string|null, connected_at: string, last_used_at: string|null}>
     */
    public function connected(User $user): array
    {
        return array_values(SocialAccount::query()->where('user_id', $user->id)->orderBy('provider')->get()
            ->map(fn (SocialAccount $a): array => [
                'provider' => $a->provider,
                'email' => $a->email,
                'connected_at' => $a->created_at->toIso8601ZuluString(),
                'last_used_at' => $a->last_used_at?->toIso8601ZuluString(),
            ])->all());
    }

    public function disconnect(User $user, string $provider): void
    {
        $deleted = SocialAccount::query()->where('user_id', $user->id)->where('provider', $provider)->delete();
        if ($deleted > 0) {
            $this->audit->record('identity.social_account.disconnected', 'person', $user->id, changes: ['provider' => $provider], actorId: $user->id, actorName: $user->name);
        }
    }

    /** @param array<string, mixed> $claims */
    private static function subject(string $provider, array $claims): ?string
    {
        if ($provider === 'microsoft') {
            $tid = $claims['tid'] ?? null;
            $oid = $claims['oid'] ?? null;

            return is_string($tid) && is_string($oid) ? $tid.':'.$oid : null;
        }

        return is_string($claims['sub'] ?? null) ? $claims['sub'] : null;
    }

    private function match(string $provider, string $subject, ?string $email, bool $emailVerified): ?User
    {
        $account = SocialAccount::query()->where('provider', $provider)->where('subject', $subject)->first();
        if ($account !== null) {
            $account->forceFill(['last_used_at' => now()])->save();

            return User::query()->find($account->user_id);
        }

        // First time with Google: a verified Google address matches a confirmed address here.
        if ($provider !== 'google' || ! $emailVerified || $email === null) {
            return null;
        }
        $user = User::query()->where(DB::raw('lower(email)'), $email)->whereNotNull('email_verified_at')->first();
        if ($user !== null && $this->memberships->isMember($user->id)) {
            $this->link($user->id, $provider, $subject, $email);
        }

        return $user;
    }

    private function link(string $userId, string $provider, string $subject, ?string $email): bool
    {
        $user = User::query()->find($userId);
        if (! $user instanceof User) {
            return false;
        }
        $taken = SocialAccount::query()->where('provider', $provider)->where('subject', $subject)->where('user_id', '!=', $userId)->exists();
        if ($taken) {
            return false;
        }

        SocialAccount::query()->updateOrCreate(['user_id' => $userId, 'provider' => $provider], ['subject' => $subject, 'email' => $email]);
        $this->audit->record('identity.social_account.connected', 'person', $userId, changes: ['provider' => $provider], actorId: $userId, actorName: $user->name);

        return true;
    }

    private function failed(string $host, string $client, string $result): string
    {
        return $client === 'phone'
            ? config('uwh.identity.phone_scheme').'://sign-in?'.http_build_query(['social' => $result])
            : WebUrl::to($host, 'sign-in', ['social' => $result]);
    }

    private function authorizeUrl(string $provider): string
    {
        return $provider === 'microsoft'
            ? 'https://login.microsoftonline.com/'.config('uwh.inbox.microsoft.tenant', 'common').'/oauth2/v2.0/authorize'
            : 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    private function tokenUrl(string $provider): string
    {
        return $provider === 'microsoft'
            ? 'https://login.microsoftonline.com/'.config('uwh.inbox.microsoft.tenant', 'common').'/oauth2/v2.0/token'
            : 'https://oauth2.googleapis.com/token';
    }

    private function clientId(string $provider): string
    {
        return (string) config("uwh.inbox.{$provider}.client_id");
    }

    private function clientSecret(string $provider): string
    {
        return (string) config("uwh.inbox.{$provider}.client_secret");
    }

    private function redirectUri(): string
    {
        return (string) config('uwh.identity.social_redirect');
    }

    private function key(string $token): string
    {
        return 'social-sign-in:'.$token;
    }
}
