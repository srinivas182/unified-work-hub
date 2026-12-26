<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\SsoSetting;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
use App\Support\OAuth\OAuthTokens;
use App\Support\Security\PublicHost;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Single sign-on with the company's own identity provider (Sprint 45C,
 * ADR-0129): Microsoft Entra ID, Google Workspace, or any OpenID Connect
 * provider (Okta, Auth0, JumpCloud, Keycloak).
 *
 * - The provider's app sends people back to this workspace's own address.
 * - The ID token comes straight from the provider's token endpoint over
 *   TLS; we check its audience, nonce, expiry and issuer, and that the email
 *   is in one of the company's domains (and, for Google, its hosted domain).
 * - "Required" means people in those domains can only use company sign-in;
 *   owners keep their password, so a broken provider never locks everyone out.
 * - New people from those domains can join with a chosen role, if the owner
 *   switched that on. Failures never say whether an account exists.
 */
final readonly class SingleSignOn
{
    public const KINDS = ['microsoft', 'google', 'oidc'];

    private const TTL_SECONDS = 600;

    public function __construct(
        private Cache $cache,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private MembershipContext $memberships,
        private PermissionResolver $permissions,
        private RoleCatalogue $roles,
        private UserDirectory $users,
        private HandoffService $handoffs,
        private AuditTrail $audit,
    ) {}

    public function setting(): ?SsoSetting
    {
        return SsoSetting::query()->first();
    }

    /** @return array<string, mixed> */
    public function present(string $host): array
    {
        $s = $this->setting();

        return ['setting' => $s !== null ? ['kind' => $s->kind, 'label' => $s->label, 'issuer' => $s->issuer, 'client_id' => $s->client_id, 'has_secret' => $s->client_secret !== '',
            'domains' => $s->domains, 'enabled' => $s->enabled, 'required' => $s->required, 'trust_two_step' => $s->trust_two_step, 'join_role' => $s->join_role,
            'join_company_id' => $s->join_company_id, 'tested_at' => $s->tested_at?->toIso8601String()] : null,
            'redirect_uri' => self::callbackUrl($host),
            'join_roles' => array_values(array_map(fn ($r): array => ['key' => $r->key, 'label' => $r->name], array_filter($this->roles->all(), fn ($r): bool => $r->level === 'company')))];
    }

    /**
     * Saves the provider. The tenant id (Microsoft), or the issuer address (other providers), decides where people sign in.
     *
     * @param  array{kind: string, label?: string|null, tenant?: string|null, issuer?: string|null, client_id: string, client_secret?: string|null, domains: list<string>, enabled?: bool, required?: bool, trust_two_step?: bool, join_role?: string|null, join_company_id?: string|null}  $in
     * @return array<string, mixed>
     */
    public function save(array $in, string $host): array
    {
        $existing = $this->setting();
        $issuer = match ($in['kind']) {
            'microsoft' => $this->microsoftIssuer((string) ($in['tenant'] ?? '')),
            'google' => 'https://accounts.google.com',
            default => rtrim(trim((string) ($in['issuer'] ?? '')), '/'),
        };
        $this->discover($issuer); // checks it answers like an OpenID Connect provider
        $domains = array_values(array_unique(array_map(fn (string $d): string => mb_strtolower(trim(ltrim(trim($d), '@'))), $in['domains'])));
        foreach ($domains as $d) {
            if (preg_match('/^(?=.{3,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $d) !== 1) {
                throw new ProblemException(422, 'bad-domain', 'Check the domains', "“{$d}” isn’t an email domain. Use domains like ekasi.co.za.");
            }
            if (in_array($d, ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com'], true)) {
                throw new ProblemException(422, 'public-domain', 'Use your company’s own domain', "Anyone can have a {$d} address, so it can’t be a company sign-in domain.");
            }
        }
        if ($domains === []) {
            throw new ProblemException(422, 'bad-domain', 'Add your email domain', 'Add at least one email domain, like ekasi.co.za.');
        }
        $secret = trim((string) ($in['client_secret'] ?? ''));
        if ($secret === '' && $existing === null) {
            throw new ProblemException(422, 'no-secret', 'Add the client secret', 'Paste the client secret from your identity provider’s app.');
        }
        $joinRole = $in['join_role'] ?? null;
        $joinCompany = $in['join_company_id'] ?? null;
        if ($joinRole !== null && ($this->roles->get($joinRole)?->level !== 'company' || $joinCompany === null || ! in_array($joinCompany, $this->organisations->companyIds(), true))) {
            throw new ProblemException(422, 'bad-join', 'Choose a company and role', 'New people join one company with a company role, like Staff.');
        }
        $label = trim((string) ($in['label'] ?? '')) ?: match ($in['kind']) {
            'microsoft' => 'Microsoft (company account)', 'google' => 'Google Workspace', default => 'Company sign-in'
        };
        $setting = SsoSetting::query()->updateOrCreate([], [
            'kind' => $in['kind'], 'label' => mb_substr($label, 0, 60), 'issuer' => $issuer, 'client_id' => trim($in['client_id']),
            'client_secret' => $secret !== '' ? $secret : (string) $existing?->client_secret, 'domains' => $domains,
            'enabled' => (bool) ($in['enabled'] ?? $existing->enabled ?? false), 'required' => (bool) ($in['required'] ?? false),
            'trust_two_step' => (bool) ($in['trust_two_step'] ?? true), 'join_role' => $joinRole, 'join_company_id' => $joinRole !== null ? $joinCompany : null,
        ]);
        if ($setting->required && ! $setting->enabled) {
            $setting->forceFill(['required' => false])->save();
        }
        $this->audit->record('identity.sso.changed', 'sso', $setting->id, null, ['after' => ['kind' => $setting->kind, 'domains' => $domains, 'enabled' => $setting->enabled, 'required' => $setting->required]]);

        return $this->present($host);
    }

    public function remove(): void
    {
        $s = $this->setting();
        if ($s !== null) {
            $s->delete();
            $this->audit->record('identity.sso.changed', 'sso', $s->id, null, ['after' => ['removed' => true]]);
        }
    }

    /**
     * What the sign-in page shows for an email: whether company sign-in applies, and whether it's the only way.
     * Depends only on the domain, never on whether an account exists.
     *
     * @return array{sso: bool, required: bool, label: string|null}
     */
    public function check(string $email): array
    {
        $s = $this->setting();
        $on = $s !== null && $s->enabled && $s->covers($email);

        return ['sso' => $on, 'required' => $on && $s->required, 'label' => $on ? $s->label : null];
    }

    /** The label of the button on the sign-in page, when company sign-in is on. */
    public function buttonLabel(): ?string
    {
        $s = $this->setting();

        return $s !== null && $s->enabled ? $s->label : null;
    }

    /**
     * Whether this person must use company sign-in instead of a password, Google or Microsoft personal sign-in, or a passkey.
     * Owners never are, so the workspace can't be locked out.
     */
    public function blocks(User $user): bool
    {
        $s = $this->setting();
        if ($s === null || ! $s->enabled || ! $s->required || ! $s->covers((string) $user->email)) {
            return false;
        }

        return ! $this->permissions->for($user->id)->owner;
    }

    /** Where to send the browser to sign in. The owner's test run (`test`) comes back to the settings page. */
    public function start(string $host, string $client, ?string $email, bool $test = false): string
    {
        $s = $this->setting();
        if ($s === null || (! $s->enabled && ! $test)) {
            throw new ProblemException(422, 'sso-off', 'Company sign-in is off', 'Sign in with your email and password instead.');
        }
        $config = $this->discover($s->issuer);
        $token = Str::random(40);
        $nonce = Str::random(32);
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $this->cache->put($this->key($token), ['group' => $group->id, 'host' => $host, 'client' => $client, 'nonce' => $nonce, 'test' => $test], self::TTL_SECONDS);

        return $config['authorization_endpoint'].'?'.http_build_query(array_filter([
            'client_id' => $s->client_id, 'redirect_uri' => self::callbackUrl($host), 'response_type' => 'code', 'scope' => 'openid email profile',
            'state' => $token, 'nonce' => $nonce, 'login_hint' => $email, 'prompt' => 'select_account',
            'hd' => $s->kind === 'google' ? ($s->domains[0] ?? null) : null,
        ]));
    }

    /** Back from the identity provider. Returns where to send the browser. */
    public function finish(string $host, string $state, ?string $code, ?string $error): string
    {
        $pending = preg_match('/^[A-Za-z0-9]{40}$/', $state) === 1 ? $this->cache->pull($this->key($state)) : null;
        $context = $this->tenancy->current();
        if (! is_array($pending) || $context === null || $pending['group'] !== $context->groupId || $pending['host'] !== $host) {
            return WebUrl::to($host, 'sign-in', ['sso' => 'expired']);
        }
        $test = (bool) $pending['test'];
        $back = fn (string $result): string => $test ? WebUrl::to($host, 'settings/security', ['sso' => $result]) : $this->failed($host, (string) $pending['client'], $result);
        $s = $this->setting();
        if ($s === null || ($error !== null || $code === null)) {
            return $back('cancelled');
        }
        try {
            $config = $this->discover($s->issuer);
            // Sprint 54D: the token address came from the provider's own document, so it's checked and pinned too.
            $pin = PublicHost::pinned($config['token_endpoint'], [443]) ?? throw new \RuntimeException('The provider’s token address isn’t allowed.');
            $claims = OAuthTokens::exchangeForIdToken($config['token_endpoint'], $s->client_id, $s->client_secret, self::callbackUrl($host), $code, (string) $pending['nonce'], $pin);
        } catch (\Throwable) {
            return $back('failed');
        }
        $email = $this->email($s, $claims, $config['issuer']);
        if ($email === null) {
            return $back('not-your-domain');
        }
        if ($test) {
            $s->forceFill(['tested_at' => now()])->save();

            return $back('works');
        }
        $user = $this->users->find(Identifier::parse($email) ?? throw new \LogicException('Not an email.'));
        if ($user === null || ! $this->memberships->isMember($user->id)) {
            $user = $this->join($s, $email, $claims, $user);
            if ($user === null) {
                return $back('no-match');
            }
        }
        $this->audit->record('identity.sign_in.sso', 'person', $user->id, changes: ['provider' => $s->kind], actorId: $user->id, actorName: $user->name);
        $handoff = $this->handoffs->create($user, $context->groupId, $s->trust_two_step);

        return $pending['client'] === 'phone'
            ? config('uwh.identity.phone_scheme').'://sign-in?'.http_build_query(['code' => $handoff, 'host' => $host])
            : WebUrl::to($host, 'sign-in/continue', ['code' => $handoff]);
    }

    public static function callbackUrl(string $host): string
    {
        $port = config('uwh.web.port');

        return config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/api/v1/auth/sso/callback';
    }

    /**
     * The verified email from the ID token, when it is in the company's domains; else null.
     *
     * @param  array<string, mixed>  $claims
     */
    private function email(SsoSetting $s, array $claims, string $issuer): ?string
    {
        if (($claims['iss'] ?? null) !== $issuer) {
            return null;
        }
        $email = is_string($claims['email'] ?? null) ? $claims['email'] : ($s->kind === 'microsoft' && is_string($claims['preferred_username'] ?? null) ? $claims['preferred_username'] : null);
        $email = $email !== null ? mb_strtolower(trim($email)) : null;
        if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false || ! $s->covers($email)) {
            return null;
        }
        if ($s->kind === 'google' && (($claims['email_verified'] ?? false) !== true || ! in_array($claims['hd'] ?? null, $s->domains, true))) {
            return null;
        }
        if ($s->kind === 'oidc' && ($claims['email_verified'] ?? true) === false) {
            return null;
        }

        return $email;
    }

    /**
     * A new person from the company's domains joins with the chosen role, when the owner switched that on.
     *
     * @param  array<string, mixed>  $claims
     */
    private function join(SsoSetting $s, string $email, array $claims, ?User $user): ?User
    {
        if ($s->join_role === null || $s->join_company_id === null) {
            return null;
        }

        return $this->memberships->withWholeGroup(fn (): User => DB::transaction(function () use ($s, $email, $claims, $user): User {
            if ($user === null) {
                $name = is_string($claims['name'] ?? null) && trim($claims['name']) !== '' ? mb_substr(trim($claims['name']), 0, 120) : explode('@', $email)[0];
                $user = User::create(['name' => $name, 'email' => $email, 'password' => Str::random(48)]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            Membership::query()->firstOrCreate(['user_id' => $user->id, 'company_id' => $s->join_company_id], ['role' => $s->join_role, 'status' => Membership::STATUS_ACTIVE]);
            $this->audit->record('identity.sso.joined', 'person', $user->id, $s->join_company_id, ['after' => ['role' => $s->join_role]], actorId: $user->id, actorName: $user->name);

            return $user;
        }));
    }

    /**
     * The provider's endpoints, from its discovery document (cached for an hour).
     *
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string}
     */
    private function discover(string $issuer): array
    {
        $parts = parse_url($issuer);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['query'])) {
            throw new ProblemException(422, 'bad-issuer', 'Check the issuer address', 'Use your provider’s https issuer address, like https://yourcompany.okta.com.');
        }
        $problem = PublicHost::problem($parts['host'], (int) ($parts['port'] ?? 443), [443]);
        if ($problem !== null) {
            throw new ProblemException(422, 'bad-issuer', 'Check the issuer address', $problem);
        }

        /** @var array{issuer: string, authorization_endpoint: string, token_endpoint: string} */
        return $this->cache->remember('sso-discovery:'.hash('sha256', $issuer), 3600, function () use ($issuer): array {
            try {
                $doc = OAuthTokens::http()->withOptions(['allow_redirects' => false, ...(PublicHost::pinned($issuer, [443]) ?? throw new \RuntimeException('Address refused.'))])->get($issuer.'/.well-known/openid-configuration')->throw()->json();
            } catch (\Throwable) {
                $doc = null;
            }
            $ok = is_array($doc) && is_string($doc['issuer'] ?? null) && rtrim($doc['issuer'], '/') === rtrim($issuer, '/');
            foreach (['authorization_endpoint', 'token_endpoint'] as $field) {
                $ok = $ok && is_string($doc[$field] ?? null) && str_starts_with($doc[$field], 'https://');
            }
            if (! $ok) {
                throw new ProblemException(422, 'bad-issuer', 'We couldn’t reach your provider', 'That address didn’t answer like an OpenID Connect provider. Check the issuer (or tenant id) and try again.');
            }

            return ['issuer' => (string) $doc['issuer'], 'authorization_endpoint' => (string) $doc['authorization_endpoint'], 'token_endpoint' => (string) $doc['token_endpoint']];
        });
    }

    private function microsoftIssuer(string $tenant): string
    {
        $tenant = mb_strtolower(trim($tenant));
        if ($tenant === '' || in_array($tenant, ['common', 'organizations', 'consumers'], true) || preg_match('/^[a-z0-9.-]{3,100}$/', $tenant) !== 1) {
            throw new ProblemException(422, 'bad-tenant', 'Add your tenant id', 'Use your Microsoft Entra tenant id (a long code like 72f988bf-…) from the Entra admin centre, not “common”.');
        }

        return "https://login.microsoftonline.com/{$tenant}/v2.0";
    }

    private function failed(string $host, string $client, string $result): string
    {
        return $client === 'phone'
            ? config('uwh.identity.phone_scheme').'://sign-in?'.http_build_query(['sso' => $result])
            : WebUrl::to($host, 'sign-in', ['sso' => $result]);
    }

    private function key(string $token): string
    {
        return 'sso-sign-in:'.hash('sha256', $token);
    }
}
