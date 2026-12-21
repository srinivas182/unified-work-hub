<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Models\Conversation;
use App\Modules\Organisation\Contracts\Organisations;

/** Links into the web app's inbox, on the company's own address when it has one. */
final readonly class InboxLinks
{
    public function __construct(private Organisations $organisations) {}

    public function conversation(Conversation $conversation): string
    {
        return $this->base($conversation->company_id).'/inbox/'.$conversation->id;
    }

    /** @param array<string, string> $query */
    public function settings(?string $companyId, array $query = []): string
    {
        return $this->base($companyId).'/settings/inbox'.($query === [] ? '' : '?'.http_build_query($query));
    }

    private function base(?string $companyId): string
    {
        $host = $companyId !== null ? $this->organisations->companyHost($companyId) : null;
        $host ??= $this->organisations->currentGroup()->primaryHost ?? '';
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return $scheme.'://'.$host.(is_numeric($port) ? ':'.$port : '');
    }
}
