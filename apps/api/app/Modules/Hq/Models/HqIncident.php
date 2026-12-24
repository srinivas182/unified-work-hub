<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Something wrong that customers should know about, on the status page (Sprint 31B).
 *
 * @property string $id
 * @property string $title
 * @property string $status investigating|identified|monitoring|resolved
 * @property string $impact minor|major
 * @property list<string> $cells
 * @property list<array{at: string, status: string, message: string}> $updates
 * @property Carbon $started_at
 * @property Carbon|null $resolved_at
 */
final class HqIncident extends Model
{
    use HasUuids;

    public const STATUSES = ['investigating', 'identified', 'monitoring', 'resolved'];

    protected $table = 'hq_incidents';

    protected $fillable = ['title', 'status', 'impact', 'cells', 'updates', 'started_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['cells' => 'array', 'updates' => 'array', 'started_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
