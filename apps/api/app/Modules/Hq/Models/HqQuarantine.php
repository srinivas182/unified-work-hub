<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A quarantine of one workspace: asked for by one HQ person, approved by
 * another, lifted with a note (Sprint 31C). Rows are kept as evidence.
 *
 * @property string $id
 * @property string $group_id
 * @property string $status requested|active|released|cancelled
 * @property string $reason
 * @property string $evidence
 * @property string $message
 * @property string $requested_by
 * @property string|null $approved_by
 * @property string|null $released_by
 * @property string|null $release_note
 * @property Carbon $requested_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $released_at
 */
final class HqQuarantine extends Model
{
    use HasUuids;

    protected $table = 'hq_quarantines';

    protected $fillable = ['group_id', 'status', 'reason', 'evidence', 'message', 'requested_by', 'approved_by', 'released_by', 'release_note', 'requested_at', 'approved_at', 'released_at'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'approved_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
