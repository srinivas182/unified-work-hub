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
                $query->whereIn($model->qualifyColumn('company_id'), $context->companyIds);
            }
        });

        static::creating(static function (Model $model): void {
            $context = app(TenantContextManager::class)->current()
                ?? throw MissingTenantContext::forWrite($model::class);

            $model->setAttribute('group_id', $context->groupId);

            if (self::isCompanyScoped($model) && $model->getAttribute('company_id') === null) {
                $model->setAttribute(
                    'company_id',
                    $context->activeCompanyId() ?? throw MissingTenantContext::forCompany($model::class),
                );
            }
        });
    }

    private static function isCompanyScoped(Model $model): bool
    {
        return property_exists($model, 'companyScoped') && (bool) (fn (): bool => $this->companyScoped)->call($model);
    }
}
