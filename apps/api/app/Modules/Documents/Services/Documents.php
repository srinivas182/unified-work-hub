<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Documents\Jobs\FinishSignedDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\Signer;
use App\Modules\Documents\Models\Template;
use App\Modules\Documents\Notifications\PleaseSign;
use App\Modules\Documents\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Documents on jobs: made from a template or uploaded, then sent for signing. */
final readonly class Documents
{
    public function __construct(
        private DocumentAccess $access,
        private Templates $templates,
        private Renderer $renderer,
        private Trail $trail,
        private Jobs $jobs,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('uwh.documents.disk'));
    }

    /** @return Collection<int, Document> */
    public function list(?string $jobId, ?string $companyId): Collection
    {
        $query = $this->access->visible(Document::query())->with('signers');
        if ($jobId !== null) {
            $query->where('job_id', $jobId);
        }
        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }

        return $query->latest()->limit(200)->get();
    }

    /** @param array<string, string> $fields extra merge values typed by the person */
    public function fromTemplate(string $templateId, ?string $companyId, ?string $jobId, ?string $title, array $fields): Document
    {
        $template = $this->templates->find($templateId);
        [$company, $job] = $this->target($companyId ?? $template->company_id, $jobId);
        $values = [
            ...array_change_key_case($fields),
            'company.name' => $this->organisations->mailBrand($company)->name,
            'date' => now()->setTimezone('Africa/Johannesburg')->format('j F Y'),
        ];
        if ($job !== null) {
            $values['job.reference'] = $job->reference;
            $values['job.title'] = $job->title;
        }
        $body = $this->renderer->merge($template->body, $values);
        $title = $title !== null && trim($title) !== '' ? trim($title) : $template->name.($job !== null ? " – {$job->reference}" : '');

        return $this->store($company, $job?->id, $template, $title, $body, $this->renderer->pdf($this->organisations->mailBrand($company), $title, $this->renderer->html($body)));
    }

    public function upload(UploadedFile $file, ?string $companyId, ?string $jobId, string $title): Document
    {
        [$company, $job] = $this->target($companyId, $jobId);
        $bytes = (string) file_get_contents((string) $file->getRealPath());
        if (! str_starts_with($bytes, '%PDF-')) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Upload a PDF.', ['errors' => ['file' => ['Upload a PDF.']]]);
        }

        return $this->store($company, $job?->id, null, $title, null, $bytes, 'upload');
    }

    /**
     * Sends the document to be signed. Each signer gets their own link by email.
     *
     * @param  list<array{name: string, email: string}>  $signers
     */
    public function send(Document $document, array $signers, ?string $message): Document
    {
        $this->access->assert(Permissions::MANAGE, $document->company_id, 'You can’t send documents for signing here.');
        if ($document->status !== 'draft') {
            throw new ProblemException(409, 'already-sent', 'Already sent', 'This document has already been sent. Make a new one to send it again.');
        }
        $links = [];
        DB::transaction(function () use ($document, $signers, &$links): void {
            foreach ($signers as $s) {
                $token = Str::random(48);
                $signer = Signer::create([
                    'company_id' => $document->company_id,
                    'document_id' => $document->id,
                    'name' => mb_substr(trim($s['name']), 0, 120),
                    'email' => strtolower(trim($s['email'])),
                    'token_hash' => hash('sha256', $token),
                    'status' => 'pending',
                    'expires_at' => now()->addDays((int) config('uwh.documents.signing_days')),
                ]);
                $links[] = [$signer, $token];
                $this->trail->record($document, 'sent', $signer, $this->access->me(), ['to' => $signer->email]);
            }
            $document->forceFill(['status' => 'out_for_signature', 'sent_at' => now()])->save();
            $this->audit->record('documents.document.sent', 'document', $document->id, $document->company_id, ['after' => ['signers' => count($signers)]]);
        });
        $brand = $this->organisations->mailBrand($document->company_id);
        $names = $this->people->names([$this->access->me()]);
        foreach ($links as [$signer, $token]) {
            Notification::route('mail', $signer->email)->notify((new PleaseSign(
                $signer->name, $document->title, $brand->name, $names[$this->access->me()] ?? $brand->name, $message, $this->signingUrl($document->company_id, $token), $signer->expires_at->toImmutable(),
            ))->withBrand($brand));
        }
        if ($document->job_id !== null) {
            $this->jobs->note($document->job_id, 'document_sent', ['title' => $document->title, 'document_id' => $document->id], internal: false);
        }

        return $document;
    }

    public function void(Document $document): Document
    {
        $this->access->assert(Permissions::MANAGE, $document->company_id, 'You can’t change documents here.');
        if (! in_array($document->status, ['draft', 'out_for_signature'], true)) {
            throw new ProblemException(409, 'finished', 'Already finished', 'Signed or declined documents can’t be cancelled.');
        }
        $document->forceFill(['status' => 'voided'])->save();
        $this->trail->record($document, 'voided', null, $this->access->me());
        $this->audit->record('documents.document.voided', 'document', $document->id, $document->company_id);

        return $document;
    }

    /** "Finish again": everyone signed but the signed copy wasn't made; start the finishing job once more. */
    public function finishAgain(Document $document): Document
    {
        $this->access->assert(Permissions::MANAGE, $document->company_id, 'You can’t change documents here.');
        if ($document->status !== 'completing') {
            throw new ProblemException(409, 'not-finishing', 'Nothing to finish', $document->status === 'signed' ? 'This document is already signed and finished.' : 'Not everyone has signed yet.');
        }
        FinishSignedDocument::dispatch((string) $this->tenancy->current()?->groupId, $document->id);
        $this->audit->record('documents.document.finish_again', 'document', $document->id, $document->company_id);

        return $document->refresh();
    }

    /** A 5-minute link to the original, the signed copy or the certificate. */
    public function link(Document $document, string $which): string
    {
        $path = match ($which) {
            'signed' => $document->signed_path,
            'certificate' => $document->certificate_path,
            default => $document->file_path,
        } ?? throw new ProblemException(404, 'not-ready', 'Not ready', 'There’s no such file for this document yet.');
        $this->trail->record($document, 'downloaded', null, $this->access->me(), ['which' => $which]);

        return URL::temporarySignedRoute('api.v1.documents.file', now()->addMinutes(5), ['document' => $document->id, 'which' => $which]);
    }

    public function signingUrl(string $companyId, string $token): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return $scheme.'://'.$host.(is_numeric($port) ? ':'.$port : '').'/sign/'.$token;
    }

    /** @return array{0: string, 1: JobRef|null} */
    private function target(?string $companyId, ?string $jobId): array
    {
        $job = $jobId !== null ? ($this->jobs->find($jobId) ?? throw new ProblemException(422, 'unknown-job', 'Job not found', 'That job doesn’t exist or you can’t see it.')) : null;
        $company = $job->companyId ?? $companyId ?? throw new ProblemException(422, 'company-required', 'Choose a company', 'Choose which company the document is from.');
        $this->access->assert(Permissions::MANAGE, $company, 'You can’t create documents in this company.');

        return [$company, $job];
    }

    private function store(string $companyId, ?string $jobId, ?Template $template, string $title, ?string $body, string $pdf, string $source = 'template'): Document
    {
        $groupId = $this->organisations->currentGroup()->id ?? throw new \LogicException('No workspace.');
        $path = "documents/{$groupId}/".Str::uuid7()->toString().'.pdf';
        self::disk()->put($path, $pdf);
        $document = Document::create([
            'company_id' => $companyId, 'job_id' => $jobId, 'template_id' => $template?->id, 'title' => mb_substr($title, 0, 200),
            'source' => $source, 'body' => $body, 'file_path' => $path, 'file_hash' => hash('sha256', $pdf), 'status' => 'draft', 'created_by' => $this->access->me(),
        ]);
        $this->trail->record($document, 'created', null, $this->access->me(), ['sha256' => $document->file_hash]);

        return $document;
    }
}
