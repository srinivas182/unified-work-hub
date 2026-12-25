<?php

declare(strict_types=1);

namespace App\Modules\Drives\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a company's invoices are saved in Drive (Sprint 45C).
 *
 * @property string $id
 * @property string $group_id
 * @property string $company_id
 * @property string $user_id
 * @property string $provider
 * @property string $folder_id
 * @property string $folder_name
 * @property bool $invoices
 * @property bool $month_folders
 */
final class CopySetting extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'drive_copy_settings';

    /** @var array<string, mixed> */
    protected $attributes = ['invoices' => true, 'month_folders' => true];

    protected $fillable = ['company_id', 'user_id', 'provider', 'folder_id', 'folder_name', 'invoices', 'month_folders'];

    protected function casts(): array
    {
        return ['invoices' => 'boolean', 'month_folders' => 'boolean'];
    }
}
