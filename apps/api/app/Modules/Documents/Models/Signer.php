<?php

declare(strict_types=1);

namespace App\Modules\Documents\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Someone asked to sign a document. Only hashes of their link token and
 * one-time code are kept.
 *
 * @property string $id
 * @property string $company_id
 * @property string $document_id
 * @property string $name
 * @property string $email
 * @property string $token_hash
 * @property string $status
 * @property string|null $code_hash
 * @property Carbon|null $code_expires_at
 * @property int $code_attempts
 * @property string|null $signature_text
 * @property string|null $signature_image_path
 * @property string|null $decline_reason
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon|null $viewed_at
 * @property Carbon|null $signed_at
 * @property Carbon|null $declined_at
 * @property Carbon $expires_at
 */
final class Signer extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'doc_signers';

    protected $fillable = [
        'company_id', 'document_id', 'name', 'email', 'token_hash', 'status', 'code_hash', 'code_expires_at', 'code_attempts',
        'signature_text', 'signature_image_path', 'decline_reason', 'ip', 'user_agent', 'viewed_at', 'signed_at', 'declined_at', 'expires_at',
    ];

    protected $hidden = ['token_hash', 'code_hash'];

    protected function casts(): array
    {
        return ['code_expires_at' => 'datetime', 'viewed_at' => 'datetime', 'signed_at' => 'datetime', 'declined_at' => 'datetime', 'expires_at' => 'datetime', 'code_attempts' => 'integer'];
    }
}
