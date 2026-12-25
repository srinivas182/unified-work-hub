<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One way the company uses personal information, for the register of processing (Sprint 44B).
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string $purpose
 * @property string $people
 * @property list<string> $kinds
 * @property string $basis
 * @property string|null $shared_with
 * @property string|null $outside_sa
 * @property string|null $kept_for
 * @property string|null $safeguards
 * @property string|null $owner_id
 * @property Carbon|null $reviewed_on
 */
final class Activity extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'popia_activities';

    /** @var array<string, mixed> */
    protected $attributes = ['kinds' => '[]'];

    protected $fillable = ['company_id', 'name', 'purpose', 'people', 'kinds', 'basis', 'shared_with', 'outside_sa', 'kept_for', 'safeguards', 'owner_id', 'reviewed_on'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'reviewed_on' => 'date'];
    }
}
