<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A payment reminder that went to the client (Sprint 22D).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $invoice_id
 * @property int|null $step days from the due date; null when sent by hand
 * @property string $channel whatsapp | email
 * @property string|null $sent_by
 * @property Carbon $sent_at
 */
final class Reminder extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'billing_reminders';

    protected $fillable = ['company_id', 'invoice_id', 'step', 'channel', 'sent_by', 'sent_at'];

    protected function casts(): array
    {
        return ['step' => 'integer', 'sent_at' => 'datetime'];
    }
}
