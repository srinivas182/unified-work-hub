<?php

declare(strict_types=1);

namespace App\Modules\Site\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\InvoiceDrafts;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Site\Events\VariationApproved;
use App\Modules\Site\Models\Variation;
use App\Modules\Site\Permissions;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Variations (Sprint 27B, ADR-0068): a price, photos and a link the client
 * approves with one tap (from WhatsApp or email). Approved variations grow the
 * job's budget and go on an invoice in one step.
 */
final readonly class Variations
{
    public function __construct(
        private SiteAccess $site,
        private Jobs $jobs,
        private InvoiceDrafts $invoices,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /** @return array<string, mixed> */
    public function list(string $jobId): array
    {
        $job = $this->site->job($jobId);
        $rows = Variation::query()->where('job_id', $job->id)->orderBy('number')->get();
        $approved = $rows->where('status', 'approved');

        return ['can_manage' => $this->site->can(Permissions::VARIATIONS, $job->companyId), 'can_invoice' => $this->invoices->canWrite($job->companyId),
            'approved_minor' => (int) $approved->sum('amount_minor'), 'unbilled' => $approved->whereNull('invoice_id')->count(),
            'variations' => array_values($rows->map(fn (Variation $v): array => $this->present($v))->all())];
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    public function create(string $jobId, string $title, ?string $description, int $amountMinor, int $extraDays, array $photos): array
    {
        $job = $this->site->job($jobId);
        $this->site->assert(Permissions::VARIATIONS, $job->companyId, 'Only owners, admins, supervisors and finance price variations.');
        if (mb_strlen(trim($title)) < 3) {
            throw $this->invalid('title', 'Say what changes (at least 3 characters).');
        }
        if ($amountMinor < 0) {
            throw $this->invalid('amount_minor', 'Enter the price.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $paths = array_map(fn (UploadedFile $f): string => $this->site->storePhoto($f, $context->groupId, $job->companyId, $job->id), array_slice($photos, 0, 6));
        $v = DB::transaction(fn (): Variation => Variation::query()->create(['company_id' => $job->companyId, 'job_id' => $job->id,
            'number' => (int) Variation::query()->where('job_id', $job->id)->orderByDesc('number')->lockForUpdate()->value('number') + 1, 'title' => trim($title),
            'description' => $description !== null && trim($description) !== '' ? trim($description) : null, 'amount_minor' => $amountMinor,
            'extra_days' => max(0, min(365, $extraDays)), 'status' => 'draft', 'photos' => array_values($paths), 'created_by' => $this->site->me()]));
        $this->jobs->note($job->id, 'site.variation.added', ['number' => $v->number, 'title' => $v->title]);
        $this->audit->record('site.variation.created', 'job', $job->id, $job->companyId, ['after' => ['number' => $v->number, 'amount_minor' => $amountMinor]]);

        return $this->present($v);
    }

    /**
     * Makes the client's link (a new one each time, so an old link stops working).
     *
     * @return array{url: string, message: string, variation: array<string, mixed>}
     */
    public function send(string $id): array
    {
        $v = $this->find($id);
        $job = $this->site->job($v->job_id);
        $this->site->assert(Permissions::VARIATIONS, $job->companyId, 'Only owners, admins, supervisors and finance send variations.');
        if (in_array($v->status, ['approved', 'declined'], true)) {
            throw new ProblemException(409, 'decided', 'Already decided', 'The client has already answered this variation.');
        }
        $token = Str::random(48);
        $v->forceFill(['token_hash' => hash('sha256', $token), 'status' => 'sent', 'sent_at' => Carbon::now()])->save();
        $url = $this->webUrl($job->companyId, '/v/'.$token);
        $brand = $this->organisations->mailBrand($job->companyId);
        $message = "{$brand->name}: variation {$v->number} on {$job->title}: {$v->title}, ".self::rand($v->amount_minor).' excl. VAT. Approve or decline here: '.$url;

        return ['url' => $url, 'message' => $message, 'variation' => $this->present($v)];
    }

    /**
     * Puts approved variations not yet invoiced on a draft invoice.
     *
     * @return array{invoice_id: string, count: int}
     */
    public function invoice(string $jobId): array
    {
        $job = $this->site->job($jobId);
        if (! $this->invoices->canWrite($job->companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t write invoices for this company.');
        }

        return DB::transaction(function () use ($job): array {
            $rows = Variation::query()->where('job_id', $job->id)->where('status', 'approved')->whereNull('invoice_id')->orderBy('number')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                throw new ProblemException(422, 'nothing', 'Nothing to bill', 'There are no approved variations waiting to be invoiced.');
            }
            $lines = array_values($rows->map(fn (Variation $v): array => ['description' => "Variation {$v->number}: {$v->title}", 'quantity_milli' => 1000, 'unit' => null, 'unit_price_minor' => $v->amount_minor])->all());
            $draft = $this->invoices->draft($job->companyId, $job->clientId, "Variations on {$job->reference} {$job->title}", $lines);
            Variation::query()->whereIn('id', $rows->pluck('id'))->update(['invoice_id' => $draft['id']]);
            $this->audit->record('site.variations.invoiced', 'job', $job->id, $job->companyId, ['after' => ['invoice_id' => $draft['id'], 'count' => $rows->count()]]);

            return ['invoice_id' => $draft['id'], 'count' => $rows->count()];
        });
    }

    // --- the client's page ---

    /** @return array<string, mixed> */
    public function page(string $token): array
    {
        return $this->withToken($token, function (Variation $v): array {
            $job = $this->jobs->findForPlatform([$v->job_id])[$v->job_id] ?? null;
            $brand = $this->organisations->mailBrand($v->company_id)->toView();
            $others = Variation::query()->where('job_id', $v->job_id)->where('status', 'approved')->sum('amount_minor');

            return ['company' => ['name' => $brand['name'], 'color' => $brand['color']], 'job' => $job?->title, 'number' => $v->number, 'title' => $v->title,
                'description' => $v->description, 'amount_minor' => $v->amount_minor, 'extra_days' => $v->extra_days, 'status' => $v->status,
                'photos' => $this->site->photoUrls($v->photos), 'decided_by' => $v->decided_by_name, 'decided_at' => $v->decided_at?->toIso8601String(),
                'note' => $v->decision_note, 'approved_so_far_minor' => (int) $others];
        });
    }

    /** @return array<string, mixed> */
    public function decide(string $token, bool $approve, string $name, ?string $note, ?string $ip): array
    {
        $name = trim($name);
        if (mb_strlen($name) < 2) {
            throw $this->invalid('name', 'Type your name.');
        }
        if (! $approve && ($note === null || mb_strlen(trim($note)) < 3)) {
            throw $this->invalid('note', 'Say why, so we can change it.');
        }

        return $this->withToken($token, function (Variation $v) use ($approve, $name, $note, $ip): array {
            if ($v->status !== 'sent') {
                throw new ProblemException(409, 'decided', 'Already answered', 'This variation has already been answered. Thank you.');
            }
            $v->forceFill(['status' => $approve ? 'approved' : 'declined', 'decided_at' => Carbon::now(), 'decided_by_name' => mb_substr($name, 0, 120),
                'decision_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 300) : null])->save();
            $this->jobs->note($v->job_id, $approve ? 'site.variation.approved' : 'site.variation.declined', ['number' => $v->number, 'by' => $v->decided_by_name], false);
            $this->audit->record($approve ? 'site.variation.approved' : 'site.variation.declined', 'job', $v->job_id, $v->company_id,
                ['after' => ['number' => $v->number, 'by' => $v->decided_by_name, 'ip' => $ip]]);
            if ($approve) {
                VariationApproved::dispatch($v->group_id, $v->company_id, $v->job_id, $v->id, $v->amount_minor);
            }

            return ['status' => $v->status];
        });
    }

    /** @return array<string, mixed> */
    private function present(Variation $v): array
    {
        return ['id' => $v->id, 'number' => $v->number, 'title' => $v->title, 'description' => $v->description, 'amount_minor' => $v->amount_minor,
            'extra_days' => $v->extra_days, 'status' => $v->status, 'photos' => $this->site->photoUrls($v->photos), 'sent_at' => $v->sent_at?->toIso8601String(),
            'decided_at' => $v->decided_at?->toIso8601String(), 'decided_by' => $v->decided_by_name, 'note' => $v->decision_note, 'invoiced' => $v->invoice_id !== null,
            'invoice_id' => $v->invoice_id];
    }

    private function find(string $id): Variation
    {
        $v = Variation::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This variation doesn’t exist.');
        $this->site->job($v->job_id);

        return $v;
    }

    /**
     * @template T
     *
     * @param  \Closure(Variation): T  $work
     * @return T
     */
    private function withToken(string $token, \Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $companies = $this->tenancy->run(new TenantContext($context->groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($context->groupId, $companies), function () use ($token, $work): mixed {
            $v = strlen($token) === 48 ? Variation::query()->where('token_hash', hash('sha256', $token))->first() : null;

            return $v instanceof Variation ? $work($v) : throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more. Ask for a new one.');
        });
    }

    private function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    public static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
