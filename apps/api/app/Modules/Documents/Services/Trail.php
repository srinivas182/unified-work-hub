<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\DocEvent;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\Signer;
use Illuminate\Http\Request;

/** Writes the signing trail: who did what to a document, when, and from where. */
final readonly class Trail
{
    public function __construct(private Request $request) {}

    /** @param array<string, mixed> $data */
    public function record(Document $document, string $action, ?Signer $signer = null, ?string $actorId = null, array $data = []): void
    {
        DocEvent::create([
            'company_id' => $document->company_id,
            'document_id' => $document->id,
            'signer_id' => $signer?->id,
            'actor_id' => $actorId,
            'action' => $action,
            'ip' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 300),
            'data' => $data,
            'occurred_at' => now(),
        ]);
    }
}
