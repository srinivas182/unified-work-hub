<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Expenses\Categories;
use App\Modules\Expenses\Events\ExpenseApproved;
use App\Modules\Expenses\Events\ExpensePaid;
use App\Modules\Expenses\Events\ExpenseSubmitted;
use App\Modules\Expenses\Models\Claim;
use App\Modules\Expenses\Models\Setting;
use App\Modules\Expenses\Notifications\ExpenseNews;
use App\Modules\Expenses\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Ai\DocumentReader;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Expense claims (Sprint 43C, ADR-0123). A person photographs the slip; it
 * is read and the claim filled in for them to check. Sending it asks for
 * approval under the group's rules (the person's manager first). Approved
 * claims go to the books; finance marks them paid.
 */
final readonly class Claims
{
    public const TZ = 'Africa/Johannesburg';

    private const RECEIPT_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'pdf'];

    public function __construct(
        private Access $access,
        private AuthFactory $auth,
        private People $people,
        private Jobs $jobs,
        private StaffDirectory $staff,
        private ApprovalRequests $approvals,
        private Organisations $organisations,
        private AuditTrail $audit,
        private ReceiptReader $reader,
        private Filesystems $files,
        private TenantContextManager $tenancy,
    ) {}

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /**
     * Keeps the photo of a slip for the claim about to be made, and reads it when reading is on.
     *
     * @return array{receipt: string, name: string, is_image: bool, suggestion: array{merchant: string|null, spent_on: string|null, amount_minor: int|null, vat_minor: int|null, category: string|null}|null}
     */
    public function receipt(string $companyId, UploadedFile $file): array
    {
        $this->assertClaim($companyId);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, self::RECEIPT_TYPES, true) || (int) $file->getSize() > 15 * 1024 * 1024) {
            throw self::invalid('file', 'Add the slip as a photo or a PDF, up to 15 MB.');
        }
        $token = Str::uuid7()->toString().'.'.$ext;
        $path = $this->folder($companyId).'/'.$token;
        $this->disk()->putFileAs(dirname($path), $file, basename($path));
        $suggestion = null;
        $mime = (string) $file->getMimeType();
        if ($this->reader->available() && in_array($mime, DocumentReader::TYPES, true)) {
            try {
                $suggestion = $this->reader->suggest($mime, (string) $this->disk()->get($path));
            } catch (ProblemException) {
                $suggestion = null; // reading is a help, never a blocker
            }
        }

        return ['receipt' => $token, 'name' => mb_substr($file->getClientOriginalName(), 0, 160), 'is_image' => $ext !== 'pdf', 'suggestion' => $suggestion];
    }

    /**
     * Claims in a company: mine, or everyone's for people who may see them.
     *
     * @return array{claims: list<array<string, mixed>>, summary: array<string, int>, can_see_all: bool, can_pay: bool}
     */
    public function list(string $companyId, string $scope, ?string $status): array
    {
        $all = $scope === 'all';
        $canAll = $this->can(Permissions::VIEW_ALL, $companyId) || $this->can(Permissions::PAY, $companyId);
        if ($all && ! $canAll) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can only see your own claims here.');
        }
        if (! $all) {
            $this->assertClaim($companyId);
        }
        $me = $this->me();
        $rows = Claim::query()->where('company_id', $companyId)->when(! $all, fn ($q) => $q->where('claimant_id', $me))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByRaw("case status when 'approved' then 0 when 'submitted' then 1 when 'declined' then 2 when 'paid' then 3 else 4 end")
            ->orderByDesc('spent_on')->orderByDesc('created_at')->limit(500)->get();
        $base = Claim::query()->where('company_id', $companyId)->when(! $all, fn ($q) => $q->where('claimant_id', $me));
        $monthStart = Carbon::now(self::TZ)->startOfMonth()->toDateString();
        $summary = [
            'waiting_minor' => (int) (clone $base)->where('status', 'submitted')->sum('amount_minor'),
            'waiting_count' => (clone $base)->where('status', 'submitted')->count(),
            'to_pay_minor' => (int) (clone $base)->where('status', 'approved')->sum('amount_minor'),
            'to_pay_count' => (clone $base)->where('status', 'approved')->count(),
            'paid_month_minor' => (int) (clone $base)->where('status', 'paid')->where('paid_on', '>=', $monthStart)->sum('amount_minor'),
        ];

        return ['claims' => $this->present(array_values($rows->all())), 'summary' => $summary, 'can_see_all' => $canAll, 'can_pay' => $this->can(Permissions::PAY, $companyId)];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $c = $this->claim($id);
        $out = $this->present([$c])[0];
        $me = $this->me();

        return [...$out,
            'receipt' => $c->receipt_path !== null ? ['name' => $c->receipt_name, 'url' => $this->receiptUrl($c), 'is_image' => ! str_ends_with(strtolower($c->receipt_path), '.pdf')] : null,
            'reason' => $c->status === 'declined' && $c->approval_request_id !== null ? $this->approvals->lastComment($c->approval_request_id) : null,
            'approval_request_id' => $c->approval_request_id,
            'can_withdraw' => $c->claimant_id === $me && $c->status === 'submitted',
            'can_pay' => $c->status === 'approved' && $this->can(Permissions::PAY, $c->company_id),
        ];
    }

    /**
     * Makes the claim and asks for approval.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $d): array
    {
        $this->assertClaim($companyId);
        $me = $this->me();
        $kind = ($d['kind'] ?? 'spend') === 'km' ? 'km' : 'spend';
        $settings = $this->settingsRow($companyId);
        $spentOn = (string) $d['spent_on'];
        if ($spentOn > Carbon::now(self::TZ)->toDateString()) {
            throw self::invalid('spent_on', 'The date can’t be in the future.');
        }
        $jobId = is_string($d['job_id'] ?? null) ? $d['job_id'] : null;
        $job = $jobId !== null ? $this->jobs->find($jobId) : null;
        if ($jobId !== null && ($job === null || $job->companyId !== $companyId)) {
            throw self::invalid('job_id', 'That job isn’t in this company.');
        }
        $fields = ['company_id' => $companyId, 'claimant_id' => $me, 'kind' => $kind, 'spent_on' => $spentOn, 'job_id' => $jobId,
            'description' => self::text($d['description'] ?? null, 300)];
        if ($kind === 'km') {
            $km = (float) ($d['km'] ?? 0);
            if ($km <= 0 || $km > 5000) {
                throw self::invalid('km', 'Say how many kilometres, up to 5 000.');
            }
            if ($fields['description'] === null) {
                throw self::invalid('description', 'Say where you drove, like “Office to Dlamini Logistics, Randburg, and back”.');
            }
            $tenths = (int) round($km * 10);
            $fields += ['category' => 'km', 'km_tenths' => $tenths, 'rate_minor' => $settings->km_rate_minor, 'amount_minor' => (int) round($tenths * $settings->km_rate_minor / 10),
                'vat_minor' => 0, 'merchant' => null];
        } else {
            $category = (string) ($d['category'] ?? 'other');
            if (! isset(Categories::ALL[$category]) || $category === 'km') {
                throw self::invalid('category', 'Choose what it was for.');
            }
            $amount = (int) ($d['amount_minor'] ?? 0);
            if ($amount <= 0) {
                throw self::invalid('amount_minor', 'Say how much you paid.');
            }
            $vat = Categories::vatClaimable($category) ? max(0, (int) ($d['vat_minor'] ?? 0)) : 0;
            if ($vat * 115 > $amount * 15 + 115) { // more than 15/115 of the total, allowing a cent of rounding
                throw self::invalid('vat_minor', 'The VAT can’t be more than 15% of the amount before VAT.');
            }
            $receipt = is_string($d['receipt'] ?? null) ? $d['receipt'] : null;
            $path = null;
            if ($receipt !== null) {
                $path = $this->folder($companyId).'/'.basename($receipt);
                if (preg_match('/^[0-9a-f-]{36}\.[a-z]{3,4}$/', basename($receipt)) !== 1 || ! $this->disk()->exists($path)) {
                    throw self::invalid('receipt', 'That photo isn’t here any more. Add it again.');
                }
            }
            $reason = self::text($d['no_receipt_reason'] ?? null, 200);
            if ($path === null && $amount > $settings->receipt_over_minor && $reason === null) {
                throw self::invalid('receipt', 'Add a photo of the slip, or say why there isn’t one.');
            }
            $fields += ['category' => $category, 'merchant' => self::text($d['merchant'] ?? null, 120), 'amount_minor' => $amount, 'vat_minor' => $vat,
                'receipt_path' => $path, 'receipt_name' => $path !== null ? self::text($d['receipt_name'] ?? null, 160) ?? 'Receipt' : null, 'no_receipt_reason' => $path === null ? $reason : null];
        }
        if (($d['confirm_duplicate'] ?? false) !== true) {
            $same = Claim::query()->where('company_id', $companyId)->where('claimant_id', $me)->where('spent_on', $spentOn)->where('amount_minor', $fields['amount_minor'])
                ->whereNotIn('status', ['withdrawn', 'declined'])->first();
            if ($same instanceof Claim) {
                throw new ProblemException(409, 'duplicate', 'Already claimed?', 'You already claimed '.self::rand($same->amount_minor).' on '.$same->spent_on->format('j M').
                    ($same->merchant !== null ? ' at '.$same->merchant : '').'. Claim it again?');
            }
        }
        $c = Claim::query()->create($fields);
        $this->ask($c, $job?->reference);
        $this->audit->record('expenses.claim.submitted', 'expense_claim', $c->id, $companyId, ['after' => ['amount' => $c->amount_minor, 'category' => $c->category]]);
        $group = (string) $this->tenancy->current()?->groupId;
        $person = (string) (Auth::user()?->getAttribute('name') ?? 'Someone');
        DB::afterCommit(fn () => ExpenseSubmitted::dispatch($group, $companyId, $c->id, (int) $c->amount_minor, (string) $c->category, $person));

        return $this->show($c->id);
    }

    /** @return array<string, mixed> */
    public function withdraw(string $id): array
    {
        $c = $this->claim($id);
        if ($c->claimant_id !== $this->me() || $c->status !== 'submitted') {
            throw new ProblemException(409, 'cant-withdraw', 'Can’t take it back', 'Only a claim still waiting for approval can be taken back, by the person who made it.');
        }
        $c->fill(['status' => 'withdrawn'])->save();
        if ($c->approval_request_id !== null) {
            $this->approvals->withdraw($c->approval_request_id);
        }
        $this->audit->record('expenses.claim.withdrawn', 'expense_claim', $c->id, $c->company_id, []);

        return $this->show($c->id);
    }

    /** Approved or turned down through Approvals (listener). */
    public function decided(ApprovalDecided $event): void
    {
        if ($event->sourceModule !== 'expenses' || $event->sourceId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($event): void {
            $c = Claim::query()->find($event->sourceId);
            if (! $c instanceof Claim || $c->approval_request_id !== $event->requestId || $c->status !== 'submitted') {
                return;
            }
            $status = match ($event->status) {
                'approved' => 'approved',
                'rejected' => 'declined',
                default => 'withdrawn',
            };
            $c->forceFill(['status' => $status, 'decided_at' => Carbon::now()])->save();
            if ($status === 'approved') {
                ExpenseApproved::dispatch($event->groupId, $c->company_id, $c->id, $c->spent_on->toDateString(), $c->category, $c->amount_minor, $c->vat_minor, $this->memo($c), Categories::accountCode($c->category));
            }
            if ($status !== 'withdrawn') {
                $this->tell($c, $status, $status === 'declined' ? $this->approvals->lastComment($event->requestId) : null);
            }
        });
    }

    /**
     * Marks approved claims as paid back.
     *
     * @param  list<string>  $ids
     * @return array{paid: int, total_minor: int}
     */
    public function pay(string $companyId, array $ids, string $paidOn, ?string $reference): array
    {
        if (! $this->can(Permissions::PAY, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t mark claims as paid in this company.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $me = $this->me();
        // Two presses (or two finance people) at once: lock the claims and check them again.
        $claims = DB::transaction(function () use ($companyId, $ids, $paidOn, $reference, $context, $me) {
            $locked = Claim::query()->where('company_id', $companyId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $claims = $locked->where('status', 'approved');
            if ($claims->count() !== count(array_unique($ids))) {
                if ($locked->count() === count(array_unique($ids)) && $locked->every(fn (Claim $c): bool => $c->status === 'paid')) {
                    throw new ProblemException(409, 'already-paid', 'Already paid', 'These claims are already marked paid. Nothing was changed.');
                }
                throw new ProblemException(409, 'not-approved', 'Some can’t be paid', 'Only approved claims in this company can be marked paid. Refresh and try again.');
            }
            foreach ($claims as $c) {
                $c->fill(['status' => 'paid', 'paid_on' => $paidOn, 'paid_by' => $me, 'paid_ref' => self::text($reference, 60)])->save();
                $this->audit->record('expenses.claim.paid', 'expense_claim', $c->id, $companyId, ['after' => ['paid_on' => $paidOn, 'reference' => $c->paid_ref]]);
                DB::afterCommit(function () use ($c, $context, $paidOn): void {
                    ExpensePaid::dispatch($context->groupId, $c->company_id, $c->id, $paidOn, $c->amount_minor, $this->memo($c));
                    $this->tell($c, 'paid', null);
                });
            }

            return $claims;
        });

        return ['paid' => $claims->count(), 'total_minor' => (int) $claims->sum('amount_minor')];
    }

    /** @return array{km_rate_minor: int, receipt_over_minor: int, sars_km_rate_minor: int, can_manage: bool, categories: list<array{key: string, label: string, vat: bool}>} */
    public function settings(string $companyId): array
    {
        $this->assertClaim($companyId);
        $s = $this->settingsRow($companyId);
        $cats = [];
        foreach (Categories::ALL as $key => [$label, $vat]) {
            if ($key !== 'km') {
                $cats[] = ['key' => $key, 'label' => $label, 'vat' => $vat];
            }
        }

        return ['km_rate_minor' => $s->km_rate_minor, 'receipt_over_minor' => $s->receipt_over_minor, 'sars_km_rate_minor' => 495,
            'can_manage' => $this->can(Permissions::SETTINGS, $companyId), 'categories' => $cats];
    }

    /**
     * @param  array{km_rate_minor?: int, receipt_over_minor?: int}  $d
     * @return array<string, mixed>
     */
    public function saveSettings(string $companyId, array $d): array
    {
        if (! $this->can(Permissions::SETTINGS, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change expense settings for this company.');
        }
        $s = $this->settingsRow($companyId);
        $s->fill(array_intersect_key($d, array_flip(['km_rate_minor', 'receipt_over_minor'])));
        $changed = $s->getDirty();
        $s->save();
        if ($changed !== []) {
            $this->audit->record('expenses.settings.changed', 'expense_settings', $s->id, $companyId, ['after' => $changed]);
        }

        return $this->settings($companyId);
    }

    /** The receipt file behind a signed link: the path must be in the caller's group. */
    public function receiptPath(string $path, string $groupId): string
    {
        if ($groupId === '' || ! str_starts_with($path, $groupId.'/') || str_contains($path, '..') || ! $this->disk()->exists($path)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That receipt isn’t there.');
        }

        return $path;
    }

    private function ask(Claim $c, ?string $jobRef): void
    {
        $name = $this->people->names([$c->claimant_id])[$c->claimant_id] ?? 'Someone';
        $what = $c->kind === 'km' ? number_format(($c->km_tenths ?? 0) / 10, 1, '.', ' ').' km' : Categories::label($c->category).($c->merchant !== null ? " at {$c->merchant}" : '');
        $details = array_values(array_filter([
            'Spent on '.$c->spent_on->format('D j M Y'),
            $c->description,
            $c->kind === 'km' ? 'At '.self::rand($c->rate_minor ?? 0).' a kilometre' : ($c->vat_minor > 0 ? 'Includes VAT of '.self::rand($c->vat_minor) : null),
            $jobRef !== null ? "For job {$jobRef}" : null,
            $c->kind === 'spend' ? ($c->receipt_path !== null ? 'Receipt attached: open the claim to see it' : 'No receipt: '.$c->no_receipt_reason) : null,
        ]));
        $manager = $this->staff->forUser($c->claimant_id, $c->company_id)?->managerId;
        $id = $this->approvals->askFor($c->company_id, 'expense', mb_substr("Expense: {$what}, {$name}", 0, 200), $c->amount_minor, implode("\n", $details), $c->job_id, $c->claimant_id,
            'expenses', $c->id, $manager !== null && $manager !== $c->claimant_id ? [$manager] : null);
        $c->forceFill(['approval_request_id' => $id])->save();
    }

    private function tell(Claim $c, string $kind, ?string $reason): void
    {
        $what = $c->kind === 'km' ? number_format(($c->km_tenths ?? 0) / 10, 1, '.', ' ').' km on '.$c->spent_on->format('j M') : Categories::label($c->category).($c->merchant !== null ? " at {$c->merchant}" : '').' on '.$c->spent_on->format('j M');
        $this->people->notify([$c->claimant_id], (new ExpenseNews($kind, $what, self::rand($c->amount_minor), $reason, $this->webUrl($c->company_id, '/expenses/'.$c->id)))
            ->withBrand($this->organisations->mailBrand($c->company_id)));
    }

    private function memo(Claim $c): string
    {
        $name = $this->people->names([$c->claimant_id])[$c->claimant_id] ?? 'Staff';

        return mb_substr('Expense claim · '.$name.' · '.($c->kind === 'km' ? number_format(($c->km_tenths ?? 0) / 10, 1, '.', ' ').' km' : Categories::label($c->category).($c->merchant !== null ? ' · '.$c->merchant : '')), 0, 160);
    }

    /**
     * @param  list<Claim>  $rows
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $names = $this->people->names(array_values(array_unique(array_map(fn (Claim $c): string => $c->claimant_id, $rows))));
        $jobIds = array_values(array_unique(array_filter(array_map(fn (Claim $c): ?string => $c->job_id, $rows), 'is_string')));
        $jobs = [];
        foreach ($jobIds === [] ? [] : $this->jobs->findMany($jobIds) as $j) {
            $jobs[$j->id] = ['id' => $j->id, 'reference' => $j->reference, 'title' => $j->title];
        }
        $me = $this->userOrNull();

        return array_map(fn (Claim $c): array => ['id' => $c->id, 'company_id' => $c->company_id, 'claimant' => ['id' => $c->claimant_id, 'name' => $names[$c->claimant_id] ?? 'Someone'],
            'mine' => $c->claimant_id === $me, 'kind' => $c->kind, 'spent_on' => $c->spent_on->toDateString(), 'merchant' => $c->merchant, 'category' => $c->category,
            'category_label' => Categories::label($c->category), 'description' => $c->description, 'amount_minor' => $c->amount_minor, 'vat_minor' => $c->vat_minor,
            'km' => $c->km_tenths !== null ? $c->km_tenths / 10 : null, 'rate_minor' => $c->rate_minor, 'job' => $c->job_id !== null ? ($jobs[$c->job_id] ?? null) : null,
            'has_receipt' => $c->receipt_path !== null, 'no_receipt_reason' => $c->no_receipt_reason, 'status' => $c->status, 'decided_at' => $c->decided_at?->toIso8601String(),
            'paid_on' => $c->paid_on?->toDateString(), 'paid_ref' => $c->paid_ref, 'created_at' => $c->created_at->toIso8601String()], $rows);
    }

    private function claim(string $id): Claim
    {
        $c = Claim::query()->find($id);
        $me = $this->userOrNull();
        $allowed = $c instanceof Claim && $me !== null && ($c->claimant_id === $me || $this->can(Permissions::VIEW_ALL, $c->company_id) || $this->can(Permissions::PAY, $c->company_id)
            || ($c->approval_request_id !== null && $this->approvals->isApprover($c->approval_request_id, $me)));
        if (! $allowed) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That claim isn’t there, or you can’t see it.');
        }

        return $c;
    }

    private function settingsRow(string $companyId): Setting
    {
        return Setting::query()->where('company_id', $companyId)->first() ?? new Setting(['company_id' => $companyId]);
    }

    private function folder(string $companyId): string
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return sprintf('%s/%s/expenses/%s', $context->groupId, $companyId, $this->me());
    }

    private function receiptUrl(Claim $c): string
    {
        return URL::temporarySignedRoute('api.v1.expenses.receipt', now()->addMinutes(30), ['p' => $c->receipt_path]);
    }

    private function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    private function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    private function assertClaim(string $companyId): void
    {
        if (! $this->can(Permissions::CLAIM, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t claim expenses in this company.');
        }
    }

    private function me(): string
    {
        return $this->userOrNull() ?? throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    private function userOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : null;
    }

    private static function text(mixed $v, int $max): ?string
    {
        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
    }

    public static function rand(int $minor): string
    {
        $whole = number_format(intdiv(abs($minor), 100), 0, '.', ' ');
        $cents = abs($minor) % 100;

        return 'R '.($minor < 0 ? '-' : '').$whole.($cents === 0 ? '' : '.'.str_pad((string) $cents, 2, '0', STR_PAD_LEFT));
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
