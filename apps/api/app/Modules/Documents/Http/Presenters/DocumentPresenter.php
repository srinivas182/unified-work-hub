<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Presenters;

use App\Modules\Documents\Models\DocEvent;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\Signer;
use App\Modules\Documents\Models\Template;
use App\Modules\Documents\Permissions;
use App\Modules\Documents\Services\DocumentAccess;
use App\Modules\Documents\Services\Renderer;

final readonly class DocumentPresenter
{
    public function __construct(private DocumentAccess $access, private Renderer $renderer) {}

    /** @return array<string, mixed> */
    public function document(Document $d, bool $withTrail = false): array
    {
        $out = [
            'id' => $d->id,
            'company_id' => $d->company_id,
            'job_id' => $d->job_id,
            'title' => $d->title,
            'source' => $d->source,
            'status' => $d->status,
            'sha256' => $d->file_hash,
            'signed_sha256' => $d->signed_hash,
            'sent_at' => $d->sent_at?->toIso8601String(),
            'completed_at' => $d->completed_at?->toIso8601String(),
            'created_at' => $d->created_at?->toIso8601String(),
            'signers' => $d->signers->map(fn (Signer $s): array => [
                'id' => $s->id, 'name' => $s->name, 'email' => $s->email, 'status' => $s->status,
                'viewed_at' => $s->viewed_at?->toIso8601String(), 'signed_at' => $s->signed_at?->toIso8601String(), 'decline_reason' => $s->decline_reason,
            ])->values()->all(),
            'can' => ['manage' => $this->access->can(Permissions::MANAGE, $d->company_id)],
        ];
        if ($withTrail) {
            $out['trail'] = DocEvent::query()->where('document_id', $d->id)->orderBy('occurred_at')->get()
                ->map(fn (DocEvent $e): array => ['action' => $e->action, 'signer_id' => $e->signer_id, 'occurred_at' => $e->occurred_at->toIso8601String()])->values()->all();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function template(Template $t): array
    {
        return [
            'id' => $t->id, 'company_id' => $t->company_id, 'name' => $t->name, 'body' => $t->body,
            'fields' => $this->renderer->fields($t->body), 'updated_at' => $t->updated_at?->toIso8601String(),
            'can_manage' => $this->access->can(Permissions::TEMPLATES, $t->company_id),
        ];
    }
}
