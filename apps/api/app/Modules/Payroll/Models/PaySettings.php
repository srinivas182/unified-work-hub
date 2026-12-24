<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A company's payroll settings (Sprint 37A).
 *
 * @property string $id
 * @property string $company_id
 * @property int $pay_day
 * @property string|null $paye_reference
 * @property string|null $uif_reference
 * @property string|null $sdl_reference
 * @property string $sdl auto|yes|no
 */
final class PaySettings extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_settings';

    protected $fillable = ['company_id', 'pay_day', 'paye_reference', 'uif_reference', 'sdl_reference', 'sdl'];

    protected function casts(): array
    {
        return ['pay_day' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
