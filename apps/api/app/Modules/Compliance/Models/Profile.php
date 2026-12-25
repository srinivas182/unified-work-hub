<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company's POPIA set-up: its Information Officer and registration (Sprint 44B).
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $officer_id
 * @property list<string> $deputy_ids
 * @property Carbon|null $registered_on
 * @property string|null $registration_ref
 * @property Carbon|null $paia_manual_on
 * @property string|null $paia_manual_url
 */
final class Profile extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'popia_profiles';

    /** @var array<string, mixed> */
    protected $attributes = ['deputy_ids' => '[]'];

    protected $fillable = ['company_id', 'officer_id', 'deputy_ids', 'registered_on', 'registration_ref', 'paia_manual_on', 'paia_manual_url'];

    protected function casts(): array
    {
        return ['deputy_ids' => 'array', 'registered_on' => 'date', 'paia_manual_on' => 'date'];
    }
}
