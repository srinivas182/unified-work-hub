<?php

declare(strict_types=1);

namespace App\Modules\Documents\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A reusable document (quote, job card, service agreement) in Markdown with
 * merge fields such as {{client.name}}. company_id null = all companies.
 *
 * @property string $id
 * @property string|null $company_id
 * @property string $name
 * @property string $body
 * @property string $created_by
 * @property Carbon|null $archived_at
 * @property Carbon|null $updated_at
 */
final class Template extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected bool $companyScoped = true;

    protected bool $groupWideRows = true;

    protected $table = 'doc_templates';

    protected $fillable = ['company_id', 'name', 'body', 'created_by', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }
}
