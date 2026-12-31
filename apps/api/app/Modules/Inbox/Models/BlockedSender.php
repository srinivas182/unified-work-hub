<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A sender whose email to one company's inbox (or the group's) is dropped (Sprint 57G).
 * `address` is a whole address (spam@bad.example) or a domain ("@bad.example").
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $address
 * @property string|null $created_by
 * @property int $times_blocked
 * @property Carbon|null $last_blocked_at
 * @property Carbon|null $created_at
 */
final class BlockedSender extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'inbox_blocked_senders';

    protected $fillable = ['company_id', 'address', 'created_by'];

    protected function casts(): array
    {
        return ['times_blocked' => 'integer', 'last_blocked_at' => 'datetime'];
    }
}
