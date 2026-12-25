<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Stock\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Who may see, use, move and manage stock in a company: per company, never guests (on top of row-level security). */
final readonly class StockAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function userIdOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }

    public function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    /** Seeing stock comes with any stock permission: someone who can use parts can see what's on hand. */
    public function canSee(string $companyId): bool
    {
        foreach ([Permissions::VIEW, Permissions::USE, Permissions::MOVE, Permissions::MANAGE] as $p) {
            if ($this->can($p, $companyId)) {
                return true;
            }
        }

        return false;
    }

    public function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    public function assertSee(string $companyId): void
    {
        if (! $this->canSee($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see stock for this company.');
        }
    }
}
