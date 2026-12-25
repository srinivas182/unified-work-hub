<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that happened to a contract (Sprint 43B).
 *
 * @property string $id
 * @property string $contract_id
 * @property string $kind
 * @property string|null $note
 * @property string|null $by_user
 * @property Carbon $created_at
 */
final class Event extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'contract_events';

    protected $fillable = ['company_id', 'contract_id', 'kind', 'note', 'by_user'];
}
