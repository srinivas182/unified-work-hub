<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A customer a partner brought: invited, signed up, paying (Sprint 46A).
 *
 * @property string $id
 * @property string $partner_id
 * @property string $customer_name
 * @property string|null $customer_email
 * @property string|null $invite_code
 * @property string|null $group_id
 * @property Carbon|null $invited_at
 * @property Carbon|null $signed_up_at
 * @property Carbon|null $first_paid_at
 * @property string|null $invited_by
 * @property Carbon $created_at
 */
final class PartnerReferral extends Model
{
    use HasUuids;

    protected $table = 'hq_partner_referrals';

    protected $fillable = ['partner_id', 'customer_name', 'customer_email', 'invite_code', 'group_id', 'invited_at', 'signed_up_at', 'first_paid_at', 'invited_by'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'signed_up_at' => 'datetime', 'first_paid_at' => 'datetime'];
    }
}
