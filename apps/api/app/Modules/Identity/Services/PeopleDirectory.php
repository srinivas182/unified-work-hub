<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\SystemRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;

final readonly class PeopleDirectory implements People
{
    public function __construct(private PermissionResolver $resolver) {}

    public function names(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        // Only people who belong to this group (memberships are group-scoped).
        $members = Membership::query()->whereIn('user_id', $userIds)->distinct()->pluck('user_id')->all();

        return User::query()->whereIn('id', $members)->pluck('name', 'id')->map(strval(...))->all();
    }

    public function assignable(string $companyId): array
    {
        $memberships = Membership::query()->active()->with(['user', 'customRole'])
            ->where(fn (Builder $q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))->get();

        $people = [];
        foreach ($memberships as $m) {
            if ($m->user === null || $this->resolver->roleGrants($m->role, $m->customRole)['level'] === SystemRole::LEVEL_GUEST) {
                continue;
            }
            $people[$m->user_id] = ['id' => $m->user_id, 'name' => $m->user->name];
        }
        uasort($people, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return array_values($people);
    }

    public function isAssignable(string $userId, string $companyId): bool
    {
        foreach ($this->assignable($companyId) as $person) {
            if ($person['id'] === $userId) {
                return true;
            }
        }

        return false;
    }

    public function colleagues(): array
    {
        $people = [];
        foreach (Membership::query()->active()->with(['user', 'customRole'])->get() as $m) {
            if ($m->user === null || $this->resolver->roleGrants($m->role, $m->customRole)['level'] === SystemRole::LEVEL_GUEST) {
                continue;
            }
            $people[$m->user_id] = ['id' => $m->user_id, 'name' => $m->user->name];
        }
        uasort($people, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return array_values($people);
    }

    public function isColleague(string $userId): bool
    {
        foreach (Membership::query()->active()->with('customRole')->where('user_id', $userId)->get() as $m) {
            if ($this->resolver->roleGrants($m->role, $m->customRole)['level'] !== SystemRole::LEVEL_GUEST) {
                return true;
            }
        }

        return false;
    }

    public function withRole(string $role, ?string $companyId): array
    {
        return array_values(Membership::query()->active()->where('role', $role)
            ->when($companyId === null, fn (Builder $q) => $q->whereNull('company_id'), fn (Builder $q) => $q->where('company_id', $companyId))
            ->distinct()->pluck('user_id')->map(strval(...))->all());
    }

    public function verifiedPhones(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $members = Membership::query()->active()->whereIn('user_id', $userIds)->distinct()->pluck('user_id')->all();

        return User::query()->whereIn('id', $members)->whereNotNull('phone')->whereNotNull('phone_verified_at')
            ->pluck('phone', 'id')->map(strval(...))->all();
    }

    public function isGuest(string $userId, string $companyId): bool
    {
        $m = Membership::query()->active()->with('customRole')->where('user_id', $userId)->where('company_id', $companyId)->first();

        return $m !== null && $this->resolver->roleGrants($m->role, $m->customRole)['level'] === SystemRole::LEVEL_GUEST;
    }

    public function notify(array $userIds, Notification $notification): void
    {
        $members = Membership::query()->active()->whereIn('user_id', $userIds)->distinct()->pluck('user_id')->all();
        $users = User::query()->whereIn('id', $members)->get();
        if ($users->isNotEmpty()) {
            Notifier::send($users, $notification);
        }
    }
}
