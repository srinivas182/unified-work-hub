<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved list, board or timeline: personal (user_id set) or shared with a
 * company (company_id) or the whole group (both null).
 *
 * @property string $id
 * @property string|null $company_id
 * @property string|null $user_id
 * @property string $name
 * @property string $layout
 * @property array<string, mixed> $filters
 */
final class SavedView extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const LAYOUTS = ['list', 'board', 'timeline'];

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'work_saved_views';

    protected $fillable = ['company_id', 'user_id', 'name', 'layout', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
