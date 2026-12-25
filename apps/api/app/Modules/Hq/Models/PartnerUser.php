<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Someone at a partner who signs in to the partner portal with an emailed link (Sprint 46A).
 *
 * @property string $id
 * @property string $partner_id
 * @property string $name
 * @property string $email
 * @property string|null $link_hash
 * @property Carbon|null $link_expires_at
 * @property Carbon|null $last_sign_in_at
 */
final class PartnerUser extends Authenticatable
{
    use HasUuids;

    protected $table = 'hq_partner_users';

    protected $fillable = ['partner_id', 'name', 'email', 'link_hash', 'link_expires_at', 'last_sign_in_at'];

    protected $hidden = ['link_hash', 'remember_token'];

    protected function casts(): array
    {
        return ['link_expires_at' => 'datetime', 'last_sign_in_at' => 'datetime'];
    }

    public function getAuthPassword(): string
    {
        return ''; // signs in with an emailed link only
    }
}
