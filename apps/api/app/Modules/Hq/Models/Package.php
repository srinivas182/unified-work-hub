<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A package we sell (ADR-0021). Versioned: a published version never changes;
 * changes go into a new draft version. Prices are integer minor units.
 *
 * @property string $id
 * @property string $key
 * @property int $version
 * @property string $name
 * @property string|null $description
 * @property string $status
 * @property list<string> $modules
 * @property list<string> $features
 * @property int $price_per_seat_minor
 * @property string $currency
 * @property int $min_seats
 * @property bool $guests_free
 * @property array{companies?: int|null, people?: int|null} $limits
 * @property int $trial_days
 * @property Carbon|null $published_at
 * @property string|null $created_by
 */
final class Package extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_SUPERSEDED = 'superseded';

    public const STATUS_RETIRED = 'retired';

    protected $table = 'hq_packages';

    protected $fillable = ['key', 'version', 'name', 'description', 'status', 'modules', 'features', 'price_per_seat_minor', 'currency', 'min_seats', 'guests_free', 'created_by', 'limits', 'trial_days'];

    protected function casts(): array
    {
        return [
            'modules' => 'array',
            'features' => 'array',
            'price_per_seat_minor' => 'integer',
            'min_seats' => 'integer',
            'version' => 'integer',
            'guests_free' => 'boolean',
            'published_at' => 'datetime',
            'limits' => 'array',
            'trial_days' => 'integer',
        ];
    }

    /** @param Builder<Package> $query */
    public function scopeSellable(Builder $query): void
    {
        $query->where('status', self::STATUS_PUBLISHED);
    }
}
