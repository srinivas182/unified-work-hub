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
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property string|null $contact_email
 * @property string|null $sic7
 * @property string|null $street
 * @property string|null $suburb
 * @property string|null $city
 * @property string|null $postal_code
 * @property bool $needs_approval
 */
final class PaySettings extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pay_settings';

    protected $fillable = ['company_id', 'pay_day', 'paye_reference', 'uif_reference', 'sdl_reference', 'sdl', 'contact_name', 'contact_phone', 'contact_email', 'sic7',
        'street', 'suburb', 'city', 'postal_code', 'needs_approval'];

    protected function casts(): array
    {
        return ['pay_day' => 'integer', 'needs_approval' => 'boolean'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
