<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Data\GroupSummary;
use App\Modules\Organisation\Data\NewGroup;
use App\Modules\Organisation\Services\CompanyService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * A ready-made workspace for tests: a group with companies, an owner, and
 * helpers to add people. Built through the real Organisation contract.
 */
final class Workspace
{
    /** @var array<string, string> company name => id */
    public array $companies = [];

    public User $owner;

    private function __construct(public GroupSummary $group) {}

    /** @param list<string> $moreCompanies */
    public static function create(string $name = 'Gatsheni Holdings', array $moreCompanies = []): self
    {
        /** @var self $workspace */
        $workspace = app(Organisations::class)->createGroup(new NewGroup($name, $name), function (GroupSummary $group) use ($moreCompanies): self {
            $workspace = new self($group);
            $workspace->companies = array_flip($group->companies);
            foreach ($moreCompanies as $company) {
                // A group named like its only company already has it (names are unique in a group).
                if (isset($workspace->companies[$company])) {
                    continue;
                }
                // Through the real service, so each company gets its own web address.
                $workspace->companies[$company] = app(CompanyService::class)->create($company)->id;
            }
            $workspace->owner = UserFactory::new()->create();
            Membership::create(['user_id' => $workspace->owner->id, 'company_id' => null, 'role' => Membership::ROLE_GROUP_OWNER]);
            GroupPolicy::create(['require_two_factor' => false]);

            return $workspace;
        });

        app(TenantContextManager::class)->clear();

        return $workspace;
    }

    /** A workspace made some other way (e.g. by a command), found by its group id. */
    public static function adopt(string $groupId, User $owner): self
    {
        $tenancy = app(TenantContextManager::class);
        $group = $tenancy->run(new TenantContext($groupId), fn () => app(Organisations::class)->currentGroup()) ?? throw new \InvalidArgumentException('No such group.');
        $workspace = new self($group);
        $workspace->companies = array_flip($group->companies);
        $workspace->owner = $owner;

        return $workspace;
    }

    public function host(): string
    {
        return $this->group->primaryHost;
    }

    public function url(string $path): string
    {
        return 'http://'.$this->host().'/api/v1/'.ltrim($path, '/');
    }

    /** A company's own web address (`{slug}.uwh.test`). */
    public function companyHost(string $name): string
    {
        return (string) $this->within(fn () => app(Organisations::class)->companyHost($this->companyId($name)));
    }

    public function companyUrl(string $name, string $path): string
    {
        return 'http://'.$this->companyHost($name).'/api/v1/'.ltrim($path, '/');
    }

    public function companyId(string $name): string
    {
        return $this->companies[$name] ?? throw new \InvalidArgumentException("No company {$name}");
    }

    /** Adds a person with a role in one company (or group-wide when $company is null). */
    public function addMember(string $role, ?string $company = null, ?User $user = null): User
    {
        $user ??= UserFactory::new()->create();

        $this->within(fn () => Membership::create([
            'user_id' => $user->id,
            'company_id' => $company === null ? null : $this->companyId($company),
            'role' => $role,
        ]));

        return $user;
    }

    /** Turns compulsory two-step on (with no grace period unless given) or off. */
    public function requireTwoFactor(bool $required = true, int $graceDays = 0): void
    {
        $this->within(fn () => GroupPolicy::query()->update([
            'require_two_factor' => $required,
            'two_factor_grace_days' => $graceDays,
            'two_factor_required_at' => $required ? now() : null,
        ]));
    }

    /** Adds a person with a custom role (built on `$base`) in one company, or group-wide. */
    public function addCustomMember(string $roleId, ?string $company = null, ?User $user = null): User
    {
        $user ??= UserFactory::new()->create();

        $this->within(fn () => Membership::create([
            'user_id' => $user->id,
            'company_id' => $company === null ? null : $this->companyId($company),
            'role' => Membership::ROLE_CUSTOM,
            'role_id' => $roleId,
        ]));

        return $user;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function within(callable $callback): mixed
    {
        return app(TenantContextManager::class)->run(
            new TenantContext($this->group->id, array_values($this->companies)),
            $callback(...),
        );
    }
}
