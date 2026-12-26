<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A connection made with keys pasted into the Integrations page (ADR-0043):
 * a payment gateway or a way of sending email. company_id null = the whole
 * group. Keys are encrypted at rest and never returned by the API.
 *
 * @property string $id
 * @property string $group_id
 * @property string|null $company_id
 * @property string $provider
 * @property string $category
 * @property string $status
 * @property string $mode
 * @property array<string, string> $credentials
 * @property array<string, mixed> $settings
 * @property Carbon|null $last_tested_at
 * @property string|null $last_error
 * @property string $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Connection extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** The last test passed (or nothing has failed since it was saved). */
    public const STATUS_CONNECTED = 'connected';

    /** The last test failed: the keys are kept so the company can fix them. */
    public const STATUS_FAILED = 'failed';

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'integration_connections';

    protected $fillable = ['company_id', 'provider', 'category', 'status', 'mode', 'credentials', 'settings', 'last_tested_at', 'last_error', 'created_by'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => TenantEncrypted::class.':array', 'settings' => 'array', 'last_tested_at' => 'datetime'];
    }
}
