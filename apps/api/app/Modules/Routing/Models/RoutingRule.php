<?php

declare(strict_types=1);

namespace App\Modules\Routing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $group_id
 * @property string $name
 * @property int $position
 * @property bool $active
 * @property list<string> $channels
 * @property list<string> $mailbox_ids
 * @property list<string> $words
 * @property list<array{company_id: string, assign: array{strategy: string, role?: string|null, skill?: string|null}}> $targets
 * @property string $pick
 * @property string|null $proposed_by
 */
final class RoutingRule extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'routing_rules';

    protected $fillable = ['name', 'position', 'active', 'channels', 'mailbox_ids', 'words', 'targets', 'pick'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'position' => 'integer', 'channels' => 'array', 'mailbox_ids' => 'array', 'words' => 'array', 'targets' => 'array'];
    }
}
