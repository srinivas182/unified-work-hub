<?php

declare(strict_types=1);

namespace App\Modules\Desk\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A help article: drafted by a person or by the AI from fixed tickets, published only by a person.
 *
 * @property string $id
 * @property string $company_id
 * @property string $status
 * @property string $title
 * @property string|null $client_id
 * @property string|null $summary
 * @property string $body
 * @property list<string> $ticket_ids
 * @property bool $drafted_by_ai
 * @property string|null $created_by
 * @property string|null $published_by
 * @property Carbon|null $published_at
 * @property int $views
 * @property int $helpful_yes
 * @property int $helpful_no
 * @property Carbon $updated_at
 */
final class Article extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ARCHIVED = 'archived';

    protected bool $companyScoped = true;

    protected $table = 'desk_articles';

    protected $fillable = ['company_id', 'status', 'title', 'summary', 'body', 'ticket_ids', 'drafted_by_ai', 'created_by', 'published_by', 'published_at', 'views', 'helpful_yes', 'helpful_no', 'client_id'];

    protected function casts(): array
    {
        return ['ticket_ids' => 'array', 'drafted_by_ai' => 'boolean', 'published_at' => 'datetime', 'views' => 'integer', 'helpful_yes' => 'integer', 'helpful_no' => 'integer'];
    }
}
