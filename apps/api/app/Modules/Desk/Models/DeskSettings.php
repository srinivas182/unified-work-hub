<?php

declare(strict_types=1);

namespace App\Modules\Desk\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The service desk in a company: on, with its ticket job type.
 *
 * @property string $id
 * @property string $company_id
 * @property string $ticket_type_id
 * @property string $enabled_by
 */
final class DeskSettings extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'desk_settings';

    protected $fillable = ['company_id', 'ticket_type_id', 'enabled_by'];
}
