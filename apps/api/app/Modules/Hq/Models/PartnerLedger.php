<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A partner's commission earned, paid out or adjusted, in cents (Sprint 46A).
 *
 * @property string $id
 * @property string $partner_id
 * @property string|null $group_id
 * @property string|null $invoice_id
 * @property string $kind commission|payout|adjustment
 * @property int $amount_minor
 * @property string|null $note
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class PartnerLedger extends Model
{
    use HasUuids;

    protected $table = 'hq_partner_ledger';

    protected $fillable = ['partner_id', 'group_id', 'invoice_id', 'kind', 'amount_minor', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }
}
