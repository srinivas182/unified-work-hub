<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An earning, deduction or employer contribution a company uses (Sprint 37A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $key
 * @property string $kind earning|deduction|employer
 * @property string $name
 * @property string|null $sars_code
 * @property int $taxable_bp
 * @property bool $uif
 * @property bool $reduces_tax
 * @property string $calc fixed|percent
 * @property bool $system
 * @property Carbon|null $archived_at
 */
final class PayItem extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const KINDS = ['earning', 'deduction', 'employer'];

    protected $table = 'pay_items';

    protected $fillable = ['company_id', 'key', 'kind', 'name', 'sars_code', 'taxable_bp', 'uif', 'reduces_tax', 'calc', 'system', 'archived_at'];

    protected function casts(): array
    {
        return ['taxable_bp' => 'integer', 'uif' => 'boolean', 'reduces_tax' => 'boolean', 'system' => 'boolean', 'archived_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
