<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A client's private link to send documents and see their open work (Sprint 27A).
 *
 * @property string $id
 * @property string $group_id
 * @property string $client_id
 * @property string $company_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property string|null $created_by
 * @property int $views
 */
final class ClientDocumentLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'client_document_links';

    protected $fillable = ['client_id', 'company_id', 'token_hash', 'expires_at', 'created_by', 'views'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'views' => 'integer'];
    }
}
