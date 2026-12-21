<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $company_id
 * @property string $label
 */
final class GuestProbe extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected string $guestGrantColumn = 'id';

    protected $fillable = ['label', 'company_id'];
}
