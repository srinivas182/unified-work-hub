<?php

declare(strict_types=1);

namespace App\Modules\Developers\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Developers\Models\ApiKey;
use App\Modules\Developers\Models\KeyRequest;
use App\Modules\Developers\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\ModuleSwitches;
use App\Support\Security\ApiKeyCaller;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * API keys for the public API (Sprint 45B, ADR-0128), Stripe-style restricted
 * keys: one company, chosen scopes, shown once, kept only as a SHA-256 hash.
 * A key acts with the permissions of the person who made it, so it can never
 * do more than they can, and stops when they leave.
 */
final readonly class ApiKeys
{
    public const PREFIX = 'uwh_live_';

    /** Requests a key may make each minute. */
    public const PER_MINUTE = 300;

    /** How long a new key lasts, in days (null: until turned off). */
    public const EXPIRY_CHOICES = [30, 90, 365];

    public function __construct(
        private Access $access,
        private AuthFactory $auth,
        private People $people,
        private ModuleRegistry $modules,
        private ModuleSwitches $switches,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private AuditTrail $audit,
        private TenantResolver $resolver,
    ) {}

    /**
     * The scopes a key can have, with whether the module behind each is on.
     *
     * @return list<array{scope: string, label: string, module: string, module_name: string, on: bool, routes: list<string>}>
     */
    public function scopes(string $companyId): array
    {
        $out = [];
        foreach ($this->modules->publicApi() as $scope => $def) {
            $out[] = ['scope' => $scope, 'label' => $def['label'], 'module' => $def['module'], 'module_name' => $this->modules->get($def['module'])->name ?? $def['module'],
                'on' => $this->switches->isOn($def['module'], $companyId), 'routes' => $def['routes']];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function list(string $companyId): array
    {
        $this->authorise($companyId);
        $keys = ApiKey::query()->where('company_id', $companyId)->orderByRaw('revoked_at is not null')->latest()->limit(100)->get();
        $names = $this->people->names(array_values(array_unique($keys->pluck('created_by')->all())));

        return array_values($keys->map(fn (ApiKey $k): array => $this->present($k, $names[$k->created_by] ?? null))->all());
    }

    /**
     * Makes a key; the full key is in the answer once and never again.
     *
     * @param  list<string>  $scopes
     * @param  list<string>  $allowedIps  Addresses or ranges (CIDR) the key may be used from; empty for any.
     * @return array<string, mixed>
     */
    public function create(string $companyId, string $name, array $scopes, ?int $days, array $allowedIps = []): array
    {
        $this->authorise($companyId);
        $known = array_keys($this->modules->publicApi());
        $scopes = array_values(array_unique([...$scopes, 'developers.me']));
        $unknown = array_diff($scopes, $known);
        if ($unknown !== []) {
            throw new ProblemException(422, 'unknown-scope', 'Unknown scope', 'These scopes don’t exist: '.implode(', ', $unknown).'.');
        }
        if (array_diff($scopes, ['developers.me']) === []) {
            throw new ProblemException(422, 'no-scope', 'Choose what the key may do', 'Pick at least one thing the key may see or change.');
        }
        if ($days !== null && ! in_array($days, self::EXPIRY_CHOICES, true)) {
            throw new ProblemException(422, 'bad-expiry', 'Choose how long the key lasts', 'Keys last 30, 90 or 365 days, or until you turn them off.');
        }
        $allowedIps = array_values(array_unique(array_filter(array_map('trim', $allowedIps), fn (string $ip): bool => $ip !== '')));
        foreach ($allowedIps as $ip) {
            if (! self::validRange($ip)) {
                throw new ProblemException(422, 'bad-address', 'Check the addresses', "“{$ip}” isn’t an IP address or range. Use addresses like 196.25.1.10 or ranges like 196.25.1.0/24.");
            }
        }
        if (count($allowedIps) > 20) {
            throw new ProblemException(422, 'bad-address', 'Check the addresses', 'Twenty addresses or ranges at most.');
        }
        $userId = $this->userId();
        $key = self::PREFIX.Str::random(40);
        $model = ApiKey::query()->create(['company_id' => $companyId, 'name' => trim($name), 'scopes' => $scopes, 'allowed_ips' => $allowedIps, 'key_prefix' => substr($key, 0, 16),
            'key_hash' => hash('sha256', $key), 'created_by' => $userId, 'expires_at' => $days !== null ? Carbon::now()->addDays($days) : null]);
        $this->audit->record('developers.key.created', 'api_key', $model->id, $companyId, ['after' => ['name' => $model->name, 'scopes' => $scopes]]);

        return [...$this->present($model, $this->people->names([$userId])[$userId] ?? null), 'key' => $key];
    }

    /** @return array<string, mixed> */
    public function revoke(string $keyId): array
    {
        $key = ApiKey::query()->find($keyId) ?? throw new ProblemException(404, 'not-found', 'Key not found', 'That key doesn’t exist or isn’t yours to change.');
        $this->authorise($key->company_id);
        if ($key->revoked_at === null) {
            $key->forceFill(['revoked_at' => Carbon::now()])->save();
            $this->audit->record('developers.key.revoked', 'api_key', $key->id, $key->company_id, ['before' => ['name' => $key->name]]);
        }

        return $this->present($key, null);
    }

    /**
     * The API key guard: the person a `uwh_live_` key acts for, or null. Every
     * failure answers the same (no hint whether a key exists). Sets the
     * request's ApiKeyCaller for the `member` middleware.
     */
    public function userForRequest(Request $request): ?Authenticatable
    {
        $bearer = $request->bearerToken();
        if (! is_string($bearer) || ! str_starts_with($bearer, self::PREFIX) || strlen($bearer) > 80) {
            return null;
        }
        // Authentication runs before the `tenant` middleware, so find the workspace from the address here;
        // `tenant` still checks the edge signature and `member` that the key belongs to this workspace.
        $groupId = $this->tenancy->current()->groupId ?? $this->resolver->resolve(strtolower($request->getHost()))?->groupId;
        if ($groupId === null) {
            return null;
        }
        $hash = hash('sha256', $bearer);
        if (RateLimiter::tooManyAttempts('api-key:'.$hash, self::PER_MINUTE)) {
            throw new ProblemException(429, 'too-many-requests', 'Too many requests', 'This key made more than '.self::PER_MINUTE.' requests in a minute. Wait a moment and try again.',
                headers: ['Retry-After' => (string) RateLimiter::availableIn('api-key:'.$hash)]);
        }
        RateLimiter::hit('api-key:'.$hash, 60);

        $key = $this->tenancy->run(new TenantContext($groupId), fn (): ?ApiKey => $this->tenancy->run(
            new TenantContext($groupId, $this->organisations->companyIds()), fn (): ?ApiKey => ApiKey::query()->where('key_hash', $hash)->first()));
        if (! $key instanceof ApiKey || ! hash_equals($key->key_hash, $hash) || ! $key->usable() || ! $this->switches->isOn('developers', $key->company_id)) {
            return null;
        }
        if ($key->allowed_ips !== [] && ! IpUtils::checkIp((string) $request->ip(), $key->allowed_ips)) {
            throw new ProblemException(403, 'address-not-allowed', 'Not from this address',
                'This key only works from the addresses its owner chose. Ask them to add this one in Settings → Developers.');
        }
        $user = $this->auth->createUserProvider('users')?->retrieveById($key->created_by);
        if ($user === null) {
            return null;
        }
        if ($key->last_used_at === null || $key->last_used_at->lt(Carbon::now()->subMinutes(5))) {
            $this->tenancy->run(new TenantContext($groupId, [$key->company_id]), fn () => $key->forceFill(['last_used_at' => Carbon::now()])->save());
        }
        $request->attributes->set(ApiKeyCaller::ATTRIBUTE, new ApiKeyCaller($key->id, $key->group_id, $key->company_id, $key->created_by, $key->name, $key->scopes));

        return $user;
    }

    /**
     * The key's last 100 requests, newest first (kept 30 days).
     *
     * @return list<array{method: string, route: string, status: int, at: string}>
     */
    public function requests(string $keyId): array
    {
        $key = ApiKey::query()->find($keyId) ?? throw new ProblemException(404, 'not-found', 'Key not found', 'That key doesn’t exist or isn’t yours to see.');
        $this->authorise($key->company_id);
        KeyRequest::query()->where('key_id', $key->id)->where('created_at', '<', Carbon::now()->subDays(30))->delete();

        return array_values(KeyRequest::query()->where('key_id', $key->id)->latest('created_at')->limit(100)->get()
            ->map(fn (KeyRequest $r): array => ['method' => $r->method, 'route' => $r->route, 'status' => $r->status, 'at' => $r->created_at->toIso8601String()])->all());
    }

    /** Notes a finished request made with a key (from the RequestHandled event). */
    public function log(ApiKeyCaller $caller, string $method, string $route, int $status): void
    {
        $this->tenancy->run(new TenantContext($caller->groupId, [$caller->companyId]), function () use ($caller, $method, $route, $status): void {
            KeyRequest::query()->create(['company_id' => $caller->companyId, 'key_id' => $caller->id, 'method' => mb_substr($method, 0, 7),
                'route' => mb_substr(str_replace('api.v1.', '', $route), 0, 80), 'status' => $status]);
        });
    }

    /**
     * What `GET /developers/me` answers to a key.
     *
     * @return array<string, mixed>
     */
    public function me(ApiKeyCaller $caller): array
    {
        $key = ApiKey::query()->find($caller->id) ?? throw new ProblemException(404, 'not-found', 'Key not found', 'That key no longer exists.');

        return ['key' => ['id' => $key->id, 'name' => $key->name, 'prefix' => $key->key_prefix, 'scopes' => $key->scopes, 'expires_at' => $key->expires_at?->toIso8601String()],
            'company' => ['id' => $key->company_id, 'name' => $this->organisations->companyNames()[$key->company_id] ?? null],
            'rate_limit' => ['per_minute' => self::PER_MINUTE]];
    }

    /** Only owners and admins of the company manage its keys and webhooks (and download the API file from the app). */
    public function assertManager(string $companyId): void
    {
        $this->authorise($companyId);
    }

    private function authorise(string $companyId): void
    {
        if (! in_array($companyId, $this->access->companiesWhere(Permissions::MANAGE), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only an owner or admin of this company can manage its API keys and webhooks.');
        }
    }

    private static function validRange(string $ip): bool
    {
        [$address, $bits] = array_pad(explode('/', $ip, 2), 2, null);
        $v6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return $bits === null || (ctype_digit($bits) && (int) $bits >= ($v6 ? 32 : 8) && (int) $bits <= ($v6 ? 128 : 32));
    }

    private function userId(): string
    {
        $id = $this->auth->guard()->id();

        return is_scalar($id) ? (string) $id : throw new \LogicException('No signed-in person.');
    }

    /** @return array<string, mixed> */
    private function present(ApiKey $k, ?string $maker): array
    {
        return ['id' => $k->id, 'company_id' => $k->company_id, 'name' => $k->name, 'prefix' => $k->key_prefix, 'scopes' => $k->scopes, 'allowed_ips' => $k->allowed_ips, 'made_by' => $maker,
            'created_at' => $k->created_at->toIso8601String(), 'last_used_at' => $k->last_used_at?->toIso8601String(), 'expires_at' => $k->expires_at?->toIso8601String(),
            'revoked_at' => $k->revoked_at?->toIso8601String(), 'status' => match (true) {
                $k->revoked_at !== null => 'off', $k->expires_at !== null && $k->expires_at->isPast() => 'expired', default => 'on'
            }];
    }
}
