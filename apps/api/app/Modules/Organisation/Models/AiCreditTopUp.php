<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A pack of AI credits bought from HQ, by its HQ invoice (added once).
 *
 * @property string $reference
 * @property string $group_id
 * @property int $credits
 */
final class AiCreditTopUp extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'organisation_ai_credit_topups';

    protected $primaryKey = 'reference';

    protected $keyType = 'string';

    protected $fillable = ['reference', 'group_id', 'credits'];
}
