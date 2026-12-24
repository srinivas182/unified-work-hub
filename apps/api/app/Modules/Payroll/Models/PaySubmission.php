<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A declaration made to SARS (Sprint 38A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $kind
 * @property string $period
 * @property int $paye_minor
 * @property int $sdl_minor
 * @property int $uif_minor
 * @property int $total_minor
 * @property string|null $prn
 * @property string|null $submitted_by
 * @property Carbon|null $submitted_at
 */
final class PaySubmission extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_submissions';

    protected $fillable = ['company_id', 'kind', 'period', 'paye_minor', 'sdl_minor', 'uif_minor', 'total_minor', 'prn', 'submitted_by', 'submitted_at'];

    protected function casts(): array
    {
        return ['paye_minor' => 'integer', 'sdl_minor' => 'integer', 'uif_minor' => 'integer', 'total_minor' => 'integer', 'submitted_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
