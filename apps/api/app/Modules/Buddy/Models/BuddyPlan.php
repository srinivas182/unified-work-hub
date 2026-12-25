<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the assistant will do once the person says yes (Sprint 47B, ADR-0011).
 *
 * @property string $id
 * @property string|null $company_id
 * @property string $conversation_id
 * @property string $user_id
 * @property list<array{action: string, label: string, method: string, path: string, body: array<string, mixed>, summary: string}> $steps
 * @property string $summary
 * @property string $status
 * @property list<array{action: string, ok: bool, status: int, message: string}> $results
 * @property Carbon $expires_at
 * @property Carbon|null $decided_at
 */
final class BuddyPlan extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** How long a draft waits for a yes. */
    public const MINUTES = 15;

    protected $table = 'buddy_plans';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'waiting', 'results' => '[]'];

    protected $fillable = ['company_id', 'conversation_id', 'user_id', 'steps', 'summary', 'status', 'results', 'expires_at', 'decided_at'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'results' => 'array', 'expires_at' => 'datetime', 'decided_at' => 'datetime'];
    }
}
