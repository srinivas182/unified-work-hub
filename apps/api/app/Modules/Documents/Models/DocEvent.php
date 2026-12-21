<?php

declare(strict_types=1);

namespace App\Modules\Documents\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of a document's signing trail (append-only in the database).
 *
 * @property string $id
 * @property string $company_id
 * @property string $document_id
 * @property string|null $signer_id
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $ip
 * @property string|null $user_agent
 * @property array<string, mixed> $data
 * @property Carbon $occurred_at
 */
final class DocEvent extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected bool $companyScoped = true;

    protected $table = 'doc_events';

    protected $fillable = ['company_id', 'document_id', 'signer_id', 'actor_id', 'action', 'ip', 'user_agent', 'data', 'occurred_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'occurred_at' => 'datetime'];
    }
}
