<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Where a company's outside payroll comes from, and where its lines land (Sprint 38D).
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $provider
 * @property string|null $external_client_id
 * @property string|null $external_client_name
 * @property array<string, string> $mappings
 */
final class PayrollSource extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'acc_payroll_sources';

    protected $fillable = ['company_id', 'provider', 'external_client_id', 'external_client_name', 'mappings'];

    protected $attributes = ['mappings' => '{}'];

    protected function casts(): array
    {
        return ['mappings' => 'array'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
