<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Contracts\DocumentsOverview;
use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Builder;

final readonly class DocumentsOverviewService implements DocumentsOverview
{
    public function __construct(private DocumentAccess $access) {}

    public function counts(?array $companyIds = null): array
    {
        $row = $this->access->visible(Document::query())->when($companyIds !== null, fn (Builder $b) => $b->whereIn('company_id', $companyIds ?? []))
            ->toBase()->selectRaw("count(*) filter (where status = 'out_for_signature') as out, count(*) filter (where status = 'signed' and updated_at >= ?) as signed", [now()->subDays(7)])
            ->first();

        return ['out_for_signature' => (int) ($row->out ?? 0), 'signed_7d' => (int) ($row->signed ?? 0)];
    }

    public function search(string $term, int $limit = 8, ?string $companyId = null): array
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';
        $q = $this->access->visible(Document::query())->when($companyId !== null, fn (Builder $b) => $b->where('company_id', $companyId))
            ->where('title', 'ilike', $like)->latest('updated_at')->limit(max(1, min(25, $limit)));

        return array_values(array_map(fn (Document $d): array => [
            'id' => $d->id, 'title' => $d->title, 'status' => $d->status, 'job_id' => $d->job_id, 'updated_at' => $d->updated_at?->toIso8601String(),
        ], $q->get()->all()));
    }
}
