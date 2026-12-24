<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One line in a customer's rewards ledger (Sprint 30D): earned for an accepted
 * idea or confirmed bug (positive), or taken off an invoice (negative).
 *
 * @property string $id
 * @property string $group_id
 * @property string $kind idea|bug|goodwill|applied|returned
 * @property int $amount_minor cents before VAT
 * @property string|null $feedback_id
 * @property string|null $invoice_id
 * @property string|null $note
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class HqReward extends Model
{
    use HasUuids;

    public const EARNED = ['idea', 'bug', 'goodwill'];

    protected $table = 'hq_rewards';

    protected $fillable = ['group_id', 'kind', 'amount_minor', 'feedback_id', 'invoice_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
