<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Makes an Eloquent model tenant-owned: the first of the two isolation layers
 * (row-level security in PostgreSQL is the second, see Rls).
 *
 * - Reads are scoped to the current group (and visible companies, when the
 *   model is company-scoped). Without a context, queries return no rows.
 * - Writes stamp `group_id` (and `company_id`) from the context and refuse to
 *   write without one.
 *
 * Models opt into company scoping by setting `protected bool $companyScoped = true;`.
 * Company-scoped models whose rows may belong to the whole group (company_id
 * null) also set `protected bool $groupWideRows = true;`. Records that can be
 * shared with guests set `protected string $guestGrantColumn = 'id';` (or the
 * parent id on child records) to match `Rls::guestAware()` (ADR-0020).
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', static function (Builder $query): void {
            $context = app(TenantContextManager::class)->current();
            $model = $query->getModel();

            if ($context === null) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->where($model->qualifyColumn('group_id'), $context->groupId);

            if (self::isCompanyScoped($model)) {
                if (self::flag($model, 'groupWideRows')) {
                    $query->where(fn (Builder $q) => $q->whereNull($model->qualifyColumn('company_id'))
                        ->orWhereIn($model->qualifyColumn('company_id'), $context->companyIds));
                } else {
                    $query->whereIn($model->qualifyColumn('company_id'), $context->companyIds);
                }
            }

            $grantColumn = self::guestGrantColumn($model);
            if ($grantColumn !== null && $context->guestCompanyIds !== []) {
                $query->where(fn (Builder $q) => $q->whereNotIn($model->qualifyColumn('company_id'), $context->guestCompanyIds)
                    ->orWhereIn($model->qualifyColumn($grantColumn), $context->grantIds));
            }
        });

        static::creating(static function (Model $model): void {
            $context = app(TenantContextManager::class)->current()
                ?? throw MissingTenantContext::forWrite($model::class);

            $model->setAttribute('group_id', $context->groupId);

            // Group-wide rows are allowed: a null company_id is left as given.
            if (self::isCompanyScoped($model) && ! self::flag($model, 'groupWideRows') && $model->getAttribute('company_id') === null) {
                $model->setAttribute(
                    'company_id',
                    $context->activeCompanyId() ?? throw MissingTenantContext::forCompany($model::class),
                );
            }
        });
    }

    private static function isCompanyScoped(Model $model): bool
    {
        return self::flag($model, 'companyScoped');
    }

    private static function flag(Model $model, string $property): bool
    {
        return property_exists($model, $property) && (bool) (fn (): mixed => $this->{$property})->call($model);
    }

    private static function guestGrantColumn(Model $model): ?string
    {
        if (! property_exists($model, 'guestGrantColumn')) {
            return null;
        }
        $column = (fn (): mixed => $this->guestGrantColumn)->call($model);

        return is_string($column) ? $column : null;
    }
}
