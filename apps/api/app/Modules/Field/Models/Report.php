<?php

declare(strict_types=1);

namespace App\Modules\Field\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A visit's filled-in job card (Sprint 42B).
 *
 * @property string $id
 * @property string $company_id
 * @property string $visit_id
 * @property string $template_name
 * @property list<array{key: string, label: string, type: string, required: bool, options?: list<string>}> $fields
 * @property array<string, mixed> $answers
 * @property list<array{path: string, field: string}> $photos
 * @property string|null $signature
 * @property string|null $signed_by
 * @property string $submitted_by
 * @property string|null $client_ref
 * @property Carbon $submitted_at
 */
final class Report extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'field_visit_reports';

    protected $fillable = ['company_id', 'visit_id', 'template_name', 'fields', 'answers', 'photos', 'signature', 'signed_by', 'submitted_by', 'client_ref', 'submitted_at'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'answers' => 'array', 'photos' => 'array', 'submitted_at' => 'datetime'];
    }
}
