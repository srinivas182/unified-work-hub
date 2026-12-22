<?php

declare(strict_types=1);

namespace App\Modules\Documents\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string|null $job_id
 * @property string|null $template_id
 * @property string $title
 * @property string $source
 * @property string|null $body
 * @property string $file_path
 * @property string $file_hash
 * @property string $status
 * @property string|null $signed_path
 * @property string|null $signed_hash
 * @property string|null $certificate_path
 * @property string|null $certificate_hash
 * @property string $created_by
 * @property Carbon|null $sent_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Document extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected $table = 'doc_documents';

    protected $fillable = [
        'company_id', 'job_id', 'template_id', 'title', 'source', 'body', 'file_path', 'file_hash', 'status',
        'signed_path', 'signed_hash', 'certificate_path', 'certificate_hash', 'created_by', 'sent_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** @return HasMany<Signer, $this> */
    public function signers(): HasMany
    {
        return $this->hasMany(Signer::class)->orderBy('created_at');
    }
}
