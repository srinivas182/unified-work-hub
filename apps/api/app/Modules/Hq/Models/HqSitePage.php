<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A website page or blog post built from blocks (Sprint 55C). Platform data, no tenant.
 *
 * @property string $id
 * @property string $kind
 * @property string $slug
 * @property string $title
 * @property string $description
 * @property string|null $keyword
 * @property list<array<string, mixed>> $blocks
 * @property string $status
 * @property string $source
 * @property string|null $topic_id
 * @property string|null $review_note
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class HqSitePage extends Model
{
    use HasUuids;

    public const KINDS = ['page', 'blog'];

    public const STATUSES = ['draft', 'review', 'published', 'rejected'];

    protected $table = 'hq_site_pages';

    protected $fillable = ['kind', 'slug', 'title', 'description', 'keyword', 'blocks', 'status', 'source', 'topic_id', 'review_note', 'created_by', 'updated_by', 'published_at'];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'published_at' => 'datetime'];
    }

    /** The public path: pages under /solutions, posts under /blog. */
    public function path(): string
    {
        return ($this->kind === 'blog' ? '/blog/' : '/solutions/').$this->slug;
    }
}
