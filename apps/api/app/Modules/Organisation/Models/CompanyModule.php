<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An optional module switched on or off for one company, with its settings
 * (Sprint 26C, ADR-0065).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $module_key
 * @property bool $enabled
 * @property array<string, mixed> $settings
 * @property string|null $changed_by
 */
final class CompanyModule extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'organisation_company_modules';

    protected $fillable = ['company_id', 'module_key', 'enabled', 'settings', 'changed_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'settings' => 'array'];
    }
}
