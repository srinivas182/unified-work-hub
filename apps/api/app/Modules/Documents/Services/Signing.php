<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Jobs\FinishSignedDocument;
use App\Modules\Documents\Models\DocEvent;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\Signer;
use App\Modules\Documents\Notifications\DocumentDeclined;
use App\Modules\Documents\Notifications\DocumentSigned;
use App\Modules\Documents\Notifications\SigningCode;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * E-signature v1 (ADR-0025): an ordinary electronic signature under ECTA
 * (Act 25 of 2002), backed by evidence. The signer opens their personal
 * link, proves they control the email address with a one-time code, types
 * their name (and may draw a signature), and agrees. Everything is in the
 * append-only trail; the finished document and a certificate carry
 * SHA-256 fingerprints so any later change can be detected.
 */
final readonly class Signing
{
    private const MAX_CODE_TRIES = 5;

    private const MAX_IMAGE_BYTES = 200_000;

    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private Renderer $renderer,
        private Trail $trail,
        private People $people,
        private Jobs $jobs,
        private Request $request,
    ) {}

    /**
     * Runs with every company in the workspace visible (the signer has no account).
     *
     * @template T
     *
     * @param  \Closure(Signer, Document): T  $work
     * @return T
     */
    public function withSigner(string $token, \Closure $work, bool $mustBeOpen = true): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()), function () use ($token, $work, $mustBeOpen): mixed {
            $signer = strlen($token) === 48 ? Signer::query()->where('token_hash', hash('sha256', $token))->first() : null;
            $document = $signer !== null ? Document::query()->find($signer->document_id) : null;
            if ($signer === null || $document === null) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This signing link isn’t valid. Check the email you received, or ask the sender for a new link.');
            }
            if ($mustBeOpen) {
                if ($document->status === 'voided') {
                    throw new ProblemException(410, 'cancelled', 'Cancelled', 'The sender cancelled this document. Nothing more to do.');
                }
                if (in_array($signer->status, ['signed', 'declined'], true)) {
                    throw new ProblemException(409, 'done', 'Already done', 'You’ve already answered this document.');
                }
                if ($signer->expires_at->isPast()) {
                    throw new ProblemException(410, 'expired', 'Link expired', 'This link has expired. Ask the sender to send it again.');
                }
            }

            return $work($signer, $document);
        });
    }

    public function view(Signer $signer, Document $document): void
    {
        if ($signer->viewed_at === null) {
            $signer->forceFill(['viewed_at' => now(), 'status' => $signer->status === 'pending' ? 'viewed' : $signer->status])->save();
            $this->trail->record($document, 'viewed', $signer);
        }
    }

    public function sendCode(Signer $signer, Document $document): void
    {
        $key = 'doc-sign-code:'.$signer->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new ProblemException(429, 'too-many', 'Please wait', 'We’ve sent several codes already. Wait a while, then try again.');
        }
        RateLimiter::hit($key, 3600);
        $code = (string) random_int(100000, 999999);
        $signer->forceFill(['code_hash' => $this->codeHash($signer, $code), 'code_expires_at' => now()->addMinutes((int) config('uwh.documents.code_minutes')), 'code_attempts' => 0])->save();
        $this->trail->record($document, 'code_sent', $signer, data: ['to' => $signer->email]);
        Notification::route('mail', $signer->email)->notify((new SigningCode($code, $document->title))->withBrand($this->organisations->mailBrand($document->company_id)));
    }

    public function sign(Signer $signer, Document $document, string $code, string $typedName, ?string $drawing): void
    {
        $this->checkCode($signer, $document, $code);
        $imagePath = $drawing !== null ? $this->storeDrawing($document, $signer, $drawing) : null;

        // A double tap, or the last two signers at once: lock the document and the signer and check again.
        $complete = DB::transaction(function () use ($signer, $document, $typedName, $imagePath): bool {
            $document = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $signer = Signer::query()->whereKey($signer->id)->lockForUpdate()->firstOrFail();
            if (in_array($signer->status, ['signed', 'declined'], true)) {
                throw new ProblemException(409, 'done', 'Already done', 'You’ve already answered this document.');
            }
            if ($document->status !== 'out_for_signature') {
                throw new ProblemException(410, 'cancelled', 'Not open for signing', 'This document isn’t waiting for signatures any more. Nothing more to do.');
            }
            $signer->forceFill([
                'status' => 'signed',
                'signature_text' => mb_substr(trim($typedName), 0, 120),
                'signature_image_path' => $imagePath,
                'signed_at' => now(),
                'ip' => $this->request->ip(),
                'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 300),
                'code_hash' => null,
            ])->save();
            $this->trail->record($document, 'signed', $signer, data: ['typed_name' => $signer->signature_text, 'drawn' => $imagePath !== null, 'document_sha256' => $document->file_hash]);
            $complete = Signer::query()->where('document_id', $document->id)->where('status', '!=', 'signed')->doesntExist();
            if ($complete) {
                // Everyone has signed: the signed copy and certificate are made in a queued job that retries.
                $document->forceFill(['status' => 'completing'])->save();
            }

            return $complete;
        });
        if ($complete) {
            $group = (string) $this->tenancy->current()?->groupId;
            FinishSignedDocument::dispatch($group, $document->id);
        }
    }

    public function decline(Signer $signer, Document $document, ?string $reason): void
    {
        DB::transaction(function () use ($signer, $document, $reason): void {
            $signer->forceFill(['status' => 'declined', 'declined_at' => now(), 'decline_reason' => $reason !== null ? mb_substr($reason, 0, 500) : null])->save();
            $document->forceFill(['status' => 'declined'])->save();
            $this->trail->record($document, 'declined', $signer, data: ['reason' => $reason]);
        });
        $this->people->notify([$document->created_by], (new DocumentDeclined($document->title, $signer->name, $reason))
            ->withBrand($this->organisations->mailBrand($document->company_id)));
    }

    /**
     * Makes the signed copy and the certificate once everyone has signed
     * (FinishSignedDocument, with retries; a sweep picks up any left behind).
     * Does nothing unless the document is waiting to be finished, so running
     * it twice is safe. Call with the whole workspace visible.
     */
    public function finish(string $documentId): void
    {
        $document = Document::query()->find($documentId);
        if (! $document instanceof Document || $document->status !== 'completing') {
            return;
        }
        $this->complete($document);
    }

    private function complete(Document $document): void
    {
        $disk = Documents::disk();
        $signers = Signer::query()->where('document_id', $document->id)->orderBy('created_at')->get();
        $brand = $this->organisations->mailBrand($document->company_id);
        $sast = static fn (?\DateTimeInterface $t): ?string => $t === null ? null : CarbonImmutable::instance($t)->setTimezone('Africa/Johannesburg')->format('j M Y H:i:s').' SAST';

        // The signed copy: a generated document gets its signature page; an uploaded PDF stays exactly as it was.
        if ($document->source === 'template' && $document->body !== null) {
            $marks = [];
            foreach ($signers as $s) {
                $marks[] = [
                    'name' => $s->name,
                    'text' => $s->signature_text,
                    'image' => $s->signature_image_path !== null ? 'data:image/png;base64,'.base64_encode((string) $disk->get($s->signature_image_path)) : null,
                    'at' => $sast($s->signed_at),
                ];
            }
            $signed = $this->renderer->pdf($brand, $document->title, $this->renderer->html($document->body), $marks, "Document {$document->id}");
        } else {
            $signed = (string) $disk->get($document->file_path);
        }
        $signedPath = dirname($document->file_path).'/'.Str::uuid7()->toString().'-signed.pdf';
        $disk->put($signedPath, $signed);
        $signedHash = hash('sha256', $signed);

        $events = DocEvent::query()->where('document_id', $document->id)->orderBy('occurred_at')->get();
        $e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $rows = '';
        foreach ($signers as $s) {
            $rows .= '<tr><td>'.$e($s->name).'<br><small>'.$e($s->email).'</small></td><td>'.$e($sast($s->signed_at)).'</td><td>'.$e($s->ip).'</td><td>One-time code sent to the email address; typed name “'.$e($s->signature_text).'”'.($s->signature_image_path !== null ? '; drawn signature' : '').'</td></tr>';
        }
        $trail = '';
        foreach ($events as $ev) {
            $trail .= '<tr><td>'.$e($sast($ev->occurred_at)).'</td><td>'.$e($ev->action).'</td><td>'.$e($ev->ip).'</td></tr>';
        }
        $certificate = $this->renderer->pdf($brand, 'Certificate of completion', ''
            .'<p><strong>Document:</strong> '.$e($document->title).'<br><strong>Document ID:</strong> '.$e($document->id).'</p>'
            .'<p><strong>Original SHA-256:</strong><br><code>'.$e($document->file_hash).'</code><br><strong>Signed copy SHA-256:</strong><br><code>'.$e($signedHash).'</code></p>'
            .'<h2>Signers</h2><table><tr><th>Signer</th><th>Signed</th><th>IP address</th><th>How</th></tr>'.$rows.'</table>'
            .'<h2>Trail</h2><table><tr><th>When</th><th>What</th><th>IP address</th></tr>'.$trail.'</table>'
            .'<p><small>Signed electronically under the Electronic Communications and Transactions Act 25 of 2002 (an ordinary electronic signature). '
            .'A changed file will not match the fingerprints above.</small></p>');
        $certificatePath = dirname($document->file_path).'/'.Str::uuid7()->toString().'-certificate.pdf';
        $disk->put($certificatePath, $certificate);

        $finished = DB::transaction(function () use ($document, $signedPath, $signedHash, $certificatePath, $certificate): bool {
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->first();
            if (! $locked instanceof Document || $locked->status !== 'completing') {
                return false; // another run got there first
            }
            $this->trail->record($locked, 'completed', data: ['signed_sha256' => $signedHash]);
            $locked->forceFill([
                'status' => 'signed', 'signed_path' => $signedPath, 'signed_hash' => $signedHash,
                'certificate_path' => $certificatePath, 'certificate_hash' => hash('sha256', $certificate), 'completed_at' => now(),
            ])->save();

            return true;
        });
        if (! $finished) {
            $disk->delete([$signedPath, $certificatePath]);

            return;
        }

        $notification = (new DocumentSigned($document->title, $signedPath, $certificatePath, (string) config('uwh.documents.disk')))->withBrand($brand);
        $this->people->notify([$document->created_by], $notification);
        foreach ($signers as $s) {
            Notification::route('mail', $s->email)->notify($notification);
        }
        if ($document->job_id !== null) {
            $this->jobs->note($document->job_id, 'document_signed', ['title' => $document->title, 'document_id' => $document->id], internal: false);
        }
    }

    private function checkCode(Signer $signer, Document $document, string $code): void
    {
        if ($signer->code_hash === null || $signer->code_expires_at === null || $signer->code_expires_at->isPast()) {
            throw new ProblemException(422, 'code-expired', 'Get a new code', 'That code has expired. Ask for a new one.', ['errors' => ['code' => ['Ask for a new code.']]]);
        }
        if ($signer->code_attempts >= self::MAX_CODE_TRIES) {
            throw new ProblemException(422, 'code-locked', 'Get a new code', 'Too many wrong codes. Ask for a new one.', ['errors' => ['code' => ['Ask for a new code.']]]);
        }
        if (! hash_equals($signer->code_hash, $this->codeHash($signer, trim($code)))) {
            $signer->increment('code_attempts');
            $this->trail->record($document, 'code_failed', $signer);
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'That code isn’t right. Check the latest email.', ['errors' => ['code' => ['That code isn’t right.']]]);
        }
    }

    private function codeHash(Signer $signer, string $code): string
    {
        return hash_hmac('sha256', $signer->id.':'.$code, (string) config('app.key'));
    }

    private function storeDrawing(Document $document, Signer $signer, string $dataUrl): string
    {
        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m) !== 1) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The drawn signature couldn’t be read.', ['errors' => ['drawing' => ['Draw your signature again.']]]);
        }
        $png = base64_decode($m[1], true);
        if ($png === false || strlen($png) > self::MAX_IMAGE_BYTES || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The drawn signature couldn’t be read.', ['errors' => ['drawing' => ['Draw your signature again.']]]);
        }
        $path = dirname($document->file_path).'/'.$signer->id.'-signature.png';
        Documents::disk()->put($path, $png);

        return $path;
    }
}
