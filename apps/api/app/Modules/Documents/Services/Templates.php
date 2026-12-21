<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Documents\Models\Template;
use App\Modules\Documents\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;

final readonly class Templates
{
    public function __construct(private DocumentAccess $access, private AuditTrail $audit) {}

    /** @return Collection<int, Template> */
    public function list(?string $companyId): Collection
    {
        $query = $this->access->visible(Template::query(), Permissions::VIEW, groupWideRows: true)->whereNull('archived_at');
        if ($companyId !== null) {
            $query->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'));
        }

        return $query->orderBy('name')->get();
    }

    public function find(string $id): Template
    {
        return $this->access->visible(Template::query(), Permissions::VIEW, groupWideRows: true)->whereNull('archived_at')->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This template doesn’t exist.');
    }

    public function save(?Template $template, ?string $companyId, string $name, string $body): Template
    {
        $company = $template !== null ? $template->company_id : $companyId;
        $this->access->assert(Permissions::TEMPLATES, $company, 'You can’t manage document templates here.');
        $template ??= new Template(['company_id' => $companyId, 'created_by' => $this->access->me()]);
        $template->fill(['name' => $name, 'body' => $body])->save();
        $this->audit->record('documents.template.saved', 'document_template', $template->id, $template->company_id, ['after' => ['name' => $name]]);

        return $template;
    }

    public function archive(Template $template): void
    {
        $this->access->assert(Permissions::TEMPLATES, $template->company_id, 'You can’t manage document templates here.');
        $template->forceFill(['archived_at' => now()])->save();
    }
}
