<?php

declare(strict_types=1);

namespace App\Modules\Clients\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\ClientDocumentExpiry;
use App\Modules\Clients\Models\ClientDocumentLink;
use App\Modules\Clients\Notifications\DocumentsRequested;
use App\Modules\Clients\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Documents asked of a client (Sprint 27A, ADR-0067): FICA documents asked
 * through a private link the client opens without an account, where they also
 * see their open work; staff accept or send back with a reason; accepted
 * documents that run out are asked for again by themselves.
 */
final readonly class ClientDocuments
{
    public const LINK_DAYS = 30;

    public const TYPES = ['jpg', 'jpeg', 'png', 'heic', 'webp', 'pdf'];

    public function __construct(
        private Clients $clients,
        private Access $access,
        private AuthFactory $auth,
        private Organisations $organisations,
        private People $people,
        private Jobs $jobs,
        private AuditTrail $audit,
        private Filesystems $files,
        private TenantContextManager $tenancy,
    ) {}

    /** @return array<string, mixed> */
    public function list(string $clientId): array
    {
        $client = $this->clients->find($clientId);
        $companies = $this->allowed($client);
        $docs = ClientDocument::query()->where('client_id', $client->id)->orderByDesc('created_at')->get();
        $names = $this->people->names(array_values(array_unique(array_filter($docs->pluck('decided_by')->all()))));

        return ['companies' => $companies, 'kinds' => array_map(fn (string $k, array $v): array => ['key' => $k, 'label' => $v[0], 'valid_months' => $v[1]], array_keys(ClientDocument::KINDS), ClientDocument::KINDS),
            'email' => $client->emails[0] ?? null, 'complete' => $this->complete($docs->all()),
            'documents' => array_values($docs->map(fn (ClientDocument $d): array => $this->present($d, $names))->all())];
    }

    /**
     * Asks the client for documents: adds what isn't already on file and makes a private link.
     *
     * @param  list<string>  $kinds
     * @return array{url: string, sent_to: string|null, documents: list<array<string, mixed>>}
     */
    public function request(string $clientId, string $companyId, array $kinds, ?string $note, bool $email): array
    {
        $client = $this->clients->find($clientId);
        if (! in_array($companyId, $this->allowed($client), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t ask for documents for this company.');
        }
        $kinds = array_values(array_unique(array_filter($kinds, fn (string $k): bool => isset(ClientDocument::KINDS[$k]))));
        if ($kinds === []) {
            throw $this->invalid('kinds', 'Choose at least one document.');
        }
        $have = ClientDocument::query()->where('client_id', $client->id)->whereIn('status', [ClientDocument::REQUESTED, ClientDocument::RECEIVED, ClientDocument::ACCEPTED])->pluck('kind')->all();
        foreach ($kinds as $kind) {
            if ($kind === 'other' || ! in_array($kind, $have, true)) {
                ClientDocument::query()->create(['client_id' => $client->id, 'company_id' => $companyId, 'kind' => $kind, 'label' => ClientDocument::KINDS[$kind][0],
                    'status' => ClientDocument::REQUESTED, 'requested_by' => $this->me()]);
            }
        }
        $url = $this->link($client, $companyId);
        $to = $email ? ($client->emails[0] ?? null) : null;
        if ($to !== null) {
            $this->email($client, $companyId, $to, $url, false, $note);
        }
        $this->audit->record('clients.documents.requested', 'client', $client->id, $companyId, ['after' => ['kinds' => $kinds, 'emailed' => $to !== null]]);

        return ['url' => $url, 'sent_to' => $to, 'documents' => $this->list($client->id)['documents']];
    }

    /** @return array<string, mixed> */
    public function accept(string $id): array
    {
        [$d, $client] = $this->find($id);
        if ($d->status !== ClientDocument::RECEIVED) {
            throw new ProblemException(409, 'not-received', 'Nothing to check', 'The client hasn’t sent this document yet.');
        }
        $months = ClientDocument::KINDS[$d->kind][1] ?? null;
        $d->forceFill(['status' => ClientDocument::ACCEPTED, 'decided_at' => Carbon::now(), 'decided_by' => $this->me(), 'reason' => null,
            'expires_on' => $months !== null ? SaDate::today()->addMonthsNoOverflow($months)->toDateString() : null])->save();
        if ($d->expires_on !== null) {
            ClientDocumentExpiry::query()->updateOrCreate(['document_id' => $d->id], ['group_id' => $d->group_id, 'expires_on' => $d->expires_on->toDateString()]);
        }
        $this->audit->record('clients.document.accepted', 'client', $client->id, $d->company_id, ['after' => ['kind' => $d->kind]]);

        return $this->present($d, []);
    }

    /** @return array<string, mixed> */
    public function reject(string $id, string $reason): array
    {
        [$d, $client] = $this->find($id);
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw $this->invalid('reason', 'Tell the client what’s wrong, so they can send the right one.');
        }
        $d->forceFill(['status' => ClientDocument::REJECTED, 'decided_at' => Carbon::now(), 'decided_by' => $this->me(), 'reason' => mb_substr($reason, 0, 300)])->save();
        $this->audit->record('clients.document.rejected', 'client', $client->id, $d->company_id, ['after' => ['kind' => $d->kind, 'reason' => $d->reason]]);

        return $this->present($d, []);
    }

    /** A five-minute link to a document (the signature is the permission). */
    public function fileLink(string $id): string
    {
        [$d] = $this->find($id);
        if ($d->path === null) {
            throw new ProblemException(404, 'not-found', 'No file', 'The client hasn’t sent this document yet.');
        }

        return URL::temporarySignedRoute('api.v1.clients.documents.file', now()->addMinutes(5), ['document' => $d->id]);
    }

    /** @return array{path: string, name: string}|null */
    public function file(string $groupId, string $id): ?array
    {
        return $this->inGroup($groupId, function () use ($id): ?array {
            $d = ClientDocument::query()->find($id);

            return $d instanceof ClientDocument && $d->path !== null ? ['path' => $d->path, 'name' => (string) $d->file_name] : null;
        });
    }

    // --- the client's own page (no account) ---

    /** @return array<string, mixed> */
    public function page(string $token): array
    {
        return $this->withLink($token, function (ClientDocumentLink $link, Client $client): array {
            $link->forceFill(['views' => $link->views + 1])->save();
            $docs = ClientDocument::query()->where('client_id', $client->id)->whereIn('status', [ClientDocument::REQUESTED, ClientDocument::RECEIVED, ClientDocument::REJECTED, ClientDocument::ACCEPTED])
                ->orderBy('created_at')->get();
            $brand = $this->organisations->mailBrand($link->company_id)->toView();

            return ['company' => ['name' => $brand['name'] ?? null, 'color' => $brand['color'] ?? null], 'client' => $client->name,
                'documents' => array_values($docs->map(fn (ClientDocument $d): array => ['id' => $d->id, 'label' => $d->label, 'kind' => $d->kind,
                    'status' => $d->status, 'reason' => $d->status === ClientDocument::REJECTED ? $d->reason : null, 'file_name' => $d->file_name])->all()),
                'matters' => $this->jobs->clientMatters($client->id)];
        });
    }

    /** @return array<string, mixed> */
    public function upload(string $token, string $documentId, UploadedFile $file): array
    {
        return $this->withLink($token, function (ClientDocumentLink $link, Client $client) use ($documentId, $file): array {
            $d = ClientDocument::query()->where('client_id', $client->id)->find($documentId);
            if (! $d instanceof ClientDocument || ! in_array($d->status, [ClientDocument::REQUESTED, ClientDocument::REJECTED, ClientDocument::RECEIVED], true)) {
                throw new ProblemException(404, 'not-found', 'Not found', 'This document isn’t needed any more.');
            }
            $ext = strtolower($file->getClientOriginalExtension());
            $mime = (string) $file->getMimeType();
            if (! in_array($ext, self::TYPES, true) || ! (str_starts_with($mime, 'image/') || $mime === 'application/pdf') || (int) $file->getSize() > 10 * 1024 * 1024) {
                throw $this->invalid('file', 'Send a photo or a PDF, up to 10 MB.');
            }
            $path = sprintf('%s/clients/%s/documents/%s.%s', $d->group_id, $client->id, Str::uuid7(), $ext);
            $this->disk()->putFileAs(dirname($path), $file, basename($path));
            if ($d->path !== null) {
                $this->disk()->delete($d->path);
            }
            $d->forceFill(['status' => ClientDocument::RECEIVED, 'path' => $path, 'file_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 200),
                'received_at' => Carbon::now(), 'reason' => null])->save();
            $this->audit->record('clients.document.received', 'client', $client->id, $d->company_id, ['after' => ['kind' => $d->kind]]);

            return ['id' => $d->id, 'status' => $d->status, 'file_name' => $d->file_name];
        });
    }

    /**
     * Accepted documents that ran out: marked expired and asked for again (scheduler, inside the workspace).
     *
     * @param  list<string>  $ids
     */
    public function expire(array $ids): int
    {
        $n = 0;
        foreach (ClientDocument::query()->whereIn('id', $ids)->where('status', ClientDocument::ACCEPTED)->where('expires_on', '<=', SaDate::today()->toDateString())->get() as $d) {
            $d->forceFill(['status' => ClientDocument::EXPIRED])->save();
            ClientDocument::query()->create(['client_id' => $d->client_id, 'company_id' => $d->company_id, 'kind' => $d->kind, 'label' => $d->label,
                'status' => ClientDocument::REQUESTED, 'requested_by' => $d->requested_by]);
            $client = Client::query()->find($d->client_id);
            if ($client instanceof Client && ($to = $client->emails[0] ?? null) !== null) {
                $this->email($client, $d->company_id, $to, $this->link($client, $d->company_id), true, null);
            }
            $this->audit->record('clients.document.expired', 'client', $d->client_id, $d->company_id, ['after' => ['kind' => $d->kind]]);
            $n++;
        }
        ClientDocumentExpiry::query()->whereIn('document_id', $ids)->delete();

        return $n;
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /** @param array<int, ClientDocument> $docs */
    private function complete(array $docs): bool
    {
        $open = array_filter($docs, fn (ClientDocument $d): bool => in_array($d->status, [ClientDocument::REQUESTED, ClientDocument::RECEIVED, ClientDocument::REJECTED], true));
        $accepted = array_filter($docs, fn (ClientDocument $d): bool => $d->status === ClientDocument::ACCEPTED);

        return $open === [] && $accepted !== [];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function present(ClientDocument $d, array $names): array
    {
        return ['id' => $d->id, 'kind' => $d->kind, 'label' => $d->label, 'status' => $d->status, 'company_id' => $d->company_id, 'file_name' => $d->file_name,
            'received_at' => $d->received_at?->toIso8601String(), 'expires_on' => $d->expires_on?->toDateString(), 'reason' => $d->reason,
            'decided_by' => $d->decided_by !== null ? ['id' => $d->decided_by, 'name' => $names[$d->decided_by] ?? null] : null, 'requested_on' => $d->created_at->toDateString()];
    }

    private function link(Client $client, string $companyId): string
    {
        $token = Str::random(48);
        ClientDocumentLink::query()->create(['client_id' => $client->id, 'company_id' => $companyId, 'token_hash' => hash('sha256', $token),
            'expires_at' => Carbon::now()->addDays(self::LINK_DAYS), 'created_by' => $this->auth->guard()->id()]);
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/d/'.$token;
    }

    private function email(Client $client, string $companyId, string $to, string $url, bool $again, ?string $note): void
    {
        $items = ClientDocument::query()->where('client_id', $client->id)->whereIn('status', [ClientDocument::REQUESTED, ClientDocument::REJECTED])->pluck('label')->all();
        $brand = $this->organisations->mailBrand($companyId);
        Notification::route('mail', $to)->notify((new DocumentsRequested((string) ($brand->toView()['name'] ?? 'We'), array_values(array_map('strval', $items)), $url, $again, $note))->withBrand($brand));
    }

    /**
     * @template T
     *
     * @param  \Closure(ClientDocumentLink, Client): T  $work
     * @return T
     */
    private function withLink(string $token, \Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->inGroup($context->groupId, function () use ($token, $work): mixed {
            $link = strlen($token) === 48 ? ClientDocumentLink::query()->where('token_hash', hash('sha256', $token))->first() : null;
            $client = $link !== null && $link->expires_at->isFuture() ? Client::query()->find($link->client_id) : null;
            if ($link === null || $client === null) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid or has run out. Ask for a new one.');
            }

            return $work($link, $client);
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inGroup(string $groupId, \Closure $work): mixed
    {
        $companies = $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($groupId, $companies), $work);
    }

    /** @return array{0: ClientDocument, 1: Client} */
    private function find(string $id): array
    {
        $d = ClientDocument::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This document doesn’t exist.');
        $client = $this->clients->find($d->client_id);
        if (! in_array($d->company_id, $this->allowed($client), true)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This document doesn’t exist.');
        }

        return [$d, $client];
    }

    /**
     * Companies of this client where the person may handle documents.
     *
     * @return list<string>
     */
    private function allowed(Client $client): array
    {
        $companies = array_values(array_unique(array_filter([$client->home_company_id, ...$client->company_ids])));
        $mine = array_values(array_filter($this->access->companiesWhere(Permissions::DOCUMENTS), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $allowed = $companies === [] ? $mine : array_values(array_intersect($companies, $mine));
        if ($allowed === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only owners, admins and finance handle client documents.');
        }

        return $allowed;
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
