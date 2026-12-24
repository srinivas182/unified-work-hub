<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One suspected security compromise and what we did about it (Sprint 31D).
 *
 * @property string $id
 * @property string $title
 * @property string $status open|contained|closed
 * @property Carbon $found_at
 * @property string $what_happened
 * @property string $data_kinds
 * @property list<string> $group_ids
 * @property bool $ours
 * @property int|null $people_estimate
 * @property string|null $what_to_do
 * @property Carbon|null $customers_told_at
 * @property int $customers_told
 * @property string|null $regulator_ref
 * @property Carbon|null $regulator_told_at
 * @property string|null $regulator_note
 * @property Carbon|null $contained_at
 * @property Carbon|null $closed_at
 * @property string|null $close_note
 * @property string $recorded_by
 * @property Carbon $created_at
 */
final class HqSecurityCompromise extends Model
{
    use HasUuids;

    protected $table = 'hq_security_compromises';

    protected $fillable = ['title', 'status', 'found_at', 'what_happened', 'data_kinds', 'group_ids', 'ours', 'people_estimate', 'what_to_do',
        'customers_told_at', 'customers_told', 'regulator_ref', 'regulator_told_at', 'regulator_note', 'contained_at', 'closed_at', 'close_note', 'recorded_by'];

    protected function casts(): array
    {
        return ['found_at' => 'datetime', 'group_ids' => 'array', 'ours' => 'boolean', 'customers_told_at' => 'datetime', 'regulator_told_at' => 'datetime',
            'contained_at' => 'datetime', 'closed_at' => 'datetime', 'people_estimate' => 'integer', 'customers_told' => 'integer'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }
}
