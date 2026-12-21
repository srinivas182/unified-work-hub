<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

final readonly class DocumentAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function can(string $permission, ?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide($permission);
        }

        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    public function assert(string $permission, ?string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function visible(Builder $query, string $permission = Permissions::VIEW, bool $groupWideRows = false): Builder
    {
        $companies = array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));

        return $query->where(function (Builder $q) use ($companies, $groupWideRows): void {
            $q->whereIn('company_id', $companies);
            if ($groupWideRows) {
                $q->orWhereNull('company_id');
            }
        });
    }

    public function document(string $id, string $permission = Permissions::VIEW): Document
    {
        return $this->visible(Document::query(), $permission)->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This document doesn’t exist or you can’t see it.');
    }
}
