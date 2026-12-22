<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A passkey: the public half of a key kept on the person's phone or computer.
 * The private key never leaves their device. Bound to the web address it was
 * made on (`rp_id`).
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $rp_id
 * @property string $name
 * @property string $credential_id base64url
 * @property string $public_key base64url COSE key
 * @property int $sign_count
 * @property string|null $record JSON credential record
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 */
final class Passkey extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'rp_id', 'name', 'credential_id', 'public_key', 'sign_count', 'transports', 'aaguid', 'record', 'last_used_at'];

    protected $hidden = ['record', 'public_key'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'transports' => 'array', 'sign_count' => 'integer'];
    }
}
