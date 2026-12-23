<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Scheduler bookkeeping only (ids and dates, no RLS): when an accepted client
 * document runs out (Sprint 27A).
 *
 * @property string $document_id
 * @property string $group_id
 * @property Carbon $expires_on
 */
final class ClientDocumentExpiry extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'client_document_expiry';

    protected $primaryKey = 'document_id';

    protected $keyType = 'string';

    protected $fillable = ['document_id', 'group_id', 'expires_on'];

    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }
}
