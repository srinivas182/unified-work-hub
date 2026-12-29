<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A topic waiting for the AI content engine to draft (Sprint 55D). Platform data, no tenant.
 *
 * @property string $id
 * @property string $kind
 * @property string $topic
 * @property string|null $keyword
 * @property string|null $audience
 * @property string $status
 * @property string $source
 * @property Carbon $created_at
 */
final class HqSiteTopic extends Model
{
    use HasUuids;

    protected $table = 'hq_site_topics';

    protected $fillable = ['kind', 'topic', 'keyword', 'audience', 'status', 'source'];
}
