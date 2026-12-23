<?php

declare(strict_types=1);

namespace App\Modules\Site\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Site\Models\Signoff;
use App\Modules\Site\Models\Snag;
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
 * Snags (Sprint 27B, ADR-0068): a photo and where it is, given to someone,
 * closed only with an "after" photo; the client signs off the list from a link.
 */
final readonly class Snags
{
    public function __construct(
        private SiteAccess $site,
        private Jobs $jobs,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /** @return array<string, mixed> */
    public function list(string $jobId): array
    {
        $job = $this->site->job($jobId);
        $rows = Snag::query()->where('job_id', $job->id)->orderBy('number')->get();
        $names = $this->people->names(array_values(array_unique(array_filter($rows->pluck('assignee_id')->all()))));
        $signed = Signoff::query()->where('job_id', $job->id)->whereNotNull('signed_at')->latest('signed_at')->first();

        return ['can_write' => $this->site->can(Permissions::LOG, $job->companyId), 'open' => $rows->where('status', 'open')->count(),
            'signed' => $signed === null ? null : ['by' => $signed->signed_name, 'at' => $signed->signed_at?->toIso8601String()],
            'snags' => array_values($rows->map(fn (Snag $s): array => $this->present($s, $names))->all())];
    }

    /** @return array<string, mixed> */
    public function add(string $jobId, string $title, ?string $location, ?string $assigneeId, ?UploadedFile $photo): array
    {
        $job = $this->site->job($jobId);
        $this->site->assert(Permissions::LOG, $job->companyId, 'You can’t add snags for this company.');
        if (mb_strlen(trim($title)) < 3) {
            throw $this->invalid('title', 'Say what needs fixing.');
        }
        if ($assigneeId !== null && ! $this->people->isAssignable($assigneeId, $job->companyId)) {
            throw $this->invalid('assignee_id', 'Choose someone in this company.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $path = $photo !== null ? $this->site->storePhoto($photo, $context->groupId, $job->companyId, $job->id) : null;
        $s = DB::transaction(fn (): Snag => Snag::query()->create(['company_id' => $job->companyId, 'job_id' => $job->id,
            'number' => (int) Snag::query()->where('job_id', $job->id)->orderByDesc('number')->lockForUpdate()->value('number') + 1, 'title' => trim($title),
            'location' => $location !== null && trim($location) !== '' ? mb_substr(trim($location), 0, 120) : null, 'assignee_id' => $assigneeId,
            'status' => 'open', 'before_path' => $path, 'created_by' => $this->site->me()]));
        $this->audit->record('site.snag.added', 'job', $job->id, $job->companyId, ['after' => ['number' => $s->number]]);

        return $this->present($s, $this->people->names(array_filter([$assigneeId])));
    }

    /**
     * Closes a snag with the "after" photo (or opens it again).
     *
     * @return array<string, mixed>
     */
    public function fix(string $id, ?UploadedFile $after, bool $reopen = false): array
    {
        $s = Snag::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This snag doesn’t exist.');
        $job = $this->site->job($s->job_id);
        $this->site->assert(Permissions::LOG, $job->companyId, 'You can’t change snags for this company.');
        if ($reopen) {
            $s->forceFill(['status' => 'open', 'fixed_at' => null, 'fixed_by' => null])->save();
        } else {
            if ($after === null) {
                throw $this->invalid('photo', 'Add a photo of it fixed.');
            }
            $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
            $s->forceFill(['status' => 'fixed', 'after_path' => $this->site->storePhoto($after, $context->groupId, $job->companyId, $job->id),
                'fixed_at' => Carbon::now(), 'fixed_by' => $this->site->me()])->save();
        }
        $this->audit->record($reopen ? 'site.snag.reopened' : 'site.snag.fixed', 'job', $job->id, $job->companyId, ['after' => ['number' => $s->number]]);

        return $this->present($s, $this->people->names(array_filter([$s->assignee_id])));
    }

    /**
     * A link for the client to check the list and sign it off.
     *
     * @return array{url: string, message: string}
     */
    public function signoffLink(string $jobId): array
    {
        $job = $this->site->job($jobId);
        $this->site->assert(Permissions::VARIATIONS, $job->companyId, 'Only owners, admins and supervisors ask clients to sign off.');
        $token = Str::random(48);
        Signoff::query()->create(['company_id' => $job->companyId, 'job_id' => $job->id, 'token_hash' => hash('sha256', $token), 'created_by' => $this->site->me()]);
        $host = $this->organisations->companyHost($job->companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/snags/'.$token;
        $brand = $this->organisations->mailBrand($job->companyId);

        return ['url' => $url, 'message' => "{$brand->name}: please check the snag list for {$job->title} and sign it off here: {$url}"];
    }

    /** @return array<string, mixed> */
    public function page(string $token): array
    {
        return $this->withToken($token, function (Signoff $o): array {
            $brand = $this->organisations->mailBrand($o->company_id)->toView();
            $job = $this->jobs->findForPlatform([$o->job_id])[$o->job_id] ?? null;
            $snags = Snag::query()->where('job_id', $o->job_id)->orderBy('number')->get();

            return ['company' => ['name' => $brand['name'], 'color' => $brand['color']], 'job' => $job?->title,
                'signed' => $o->signed_at === null ? null : ['by' => $o->signed_name, 'at' => $o->signed_at->toIso8601String()],
                'snags' => array_values($snags->map(fn (Snag $s): array => ['number' => $s->number, 'title' => $s->title, 'location' => $s->location, 'status' => $s->status,
                    'before' => $s->before_path !== null ? $this->site->photoUrl($s->before_path) : null, 'after' => $s->after_path !== null ? $this->site->photoUrl($s->after_path) : null])->all())];
        });
    }

    /** @return array<string, mixed> */
    public function sign(string $token, string $name, ?string $ip): array
    {
        if (mb_strlen(trim($name)) < 2) {
            throw $this->invalid('name', 'Type your name.');
        }

        return $this->withToken($token, function (Signoff $o) use ($name, $ip): array {
            if ($o->signed_at !== null) {
                throw new ProblemException(409, 'signed', 'Already signed', 'This list is already signed off. Thank you.');
            }
            $snags = Snag::query()->where('job_id', $o->job_id)->orderBy('number')->get();
            if ($snags->where('status', 'open')->isNotEmpty()) {
                throw new ProblemException(409, 'open-snags', 'Not finished yet', 'Some snags are still open. We’ll send the link again once they’re fixed.');
            }
            $o->forceFill(['signed_name' => mb_substr(trim($name), 0, 120), 'signed_at' => Carbon::now(), 'ip' => $ip,
                'snapshot' => $snags->map(fn (Snag $s): array => ['number' => $s->number, 'title' => $s->title, 'fixed_at' => $s->fixed_at?->toIso8601String()])->values()->all()])->save();
            $this->jobs->note($o->job_id, 'site.snags.signed', ['by' => $o->signed_name], false);
            $this->audit->record('site.snags.signed', 'job', $o->job_id, $o->company_id, ['after' => ['by' => $o->signed_name, 'ip' => $ip]]);

            return ['signed' => ['by' => $o->signed_name, 'at' => $o->signed_at?->toIso8601String()]];
        });
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function present(Snag $s, array $names): array
    {
        return ['id' => $s->id, 'number' => $s->number, 'title' => $s->title, 'location' => $s->location, 'status' => $s->status,
            'assignee' => $s->assignee_id !== null ? ['id' => $s->assignee_id, 'name' => $names[$s->assignee_id] ?? null] : null,
            'before' => $s->before_path !== null ? $this->site->photoUrl($s->before_path) : null, 'after' => $s->after_path !== null ? $this->site->photoUrl($s->after_path) : null,
            'fixed_at' => $s->fixed_at?->toIso8601String()];
    }

    /**
     * @template T
     *
     * @param  \Closure(Signoff): T  $work
     * @return T
     */
    private function withToken(string $token, \Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $companies = $this->tenancy->run(new TenantContext($context->groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($context->groupId, $companies), function () use ($token, $work): mixed {
            $o = strlen($token) === 48 ? Signoff::query()->where('token_hash', hash('sha256', $token))->first() : null;

            return $o instanceof Signoff ? $work($o) : throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more. Ask for a new one.');
        });
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
