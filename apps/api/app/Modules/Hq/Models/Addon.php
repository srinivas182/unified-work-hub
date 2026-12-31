<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something HQ sells on top of a package (Sprint 57H): per person or flat a month, before VAT.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $pricing
 * @property int $price_minor
 * @property string $currency
 * @property string|null $module
 * @property string $status
 * @property string|null $created_by
 */
final class Addon extends Model
{
    use HasUuids;

    public const PER_PERSON = 'per_person';

    public const FLAT = 'flat';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    protected $table = 'hq_addons';

    protected $fillable = ['key', 'name', 'description', 'pricing', 'price_minor', 'currency', 'module', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['price_minor' => 'integer'];
    }

    /** The monthly price before VAT for this many people (per person) or this many (flat). */
    public function monthly(int $seats, int $quantity): int
    {
        return $this->price_minor * ($this->pricing === self::PER_PERSON ? max(1, $seats) : max(1, $quantity));
    }
}
