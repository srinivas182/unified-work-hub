<?php

declare(strict_types=1);

namespace App\Modules\Credits\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A company's WhatsApp credit (Sprint 29D). company_id null is the group's own inbox.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property int $balance_minor
 * @property int $low_alert_minor
 * @property int|null $auto_topup_minor
 * @property Carbon|null $alerted_at
 * @property Carbon|null $auto_topup_at
 */
final class Wallet extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'credits_wallets';

    protected $fillable = ['company_id', 'balance_minor', 'low_alert_minor', 'auto_topup_minor', 'alerted_at', 'auto_topup_at'];

    protected function casts(): array
    {
        return ['balance_minor' => 'integer', 'low_alert_minor' => 'integer', 'auto_topup_minor' => 'integer', 'alerted_at' => 'datetime', 'auto_topup_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
