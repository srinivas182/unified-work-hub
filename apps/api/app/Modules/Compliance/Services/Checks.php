<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Compliance\Contracts\ComplianceStarters;
use App\Modules\Compliance\Library;
use App\Modules\Compliance\Models\Certificate;
use App\Modules\Compliance\Models\Checklist;
use App\Modules\Compliance\Models\Due;
use App\Modules\Compliance\Models\Run;
use App\Modules\Compliance\Notifications\ComplianceNews;
use App\Modules\Compliance\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Compliance checks and certificates (Sprint 44A, ADR-0124). Checks repeat
 * on a schedule and are done on a phone; each failed item becomes a job to
 * fix it, for the checklist's owner. A check not done before the next one
 * is due is recorded as missed and the owner told. Certificates and licences
 * get a job before they expire, with reminders.
 */
final readonly class Checks implements ComplianceStarters
{
    public const TZ = 'Africa/Johannesburg';

    public const EVERY = ['day', 'week', 'month', 'quarter', 'year'];

    public const ALERT_CHOICES = [30, 60, 90];

    public function __construct(
        private Access $access,
        private AuthFactory $auth,
        private People $people,
        private Jobs $jobs,
        private Organisations $organisations,
        private AuditTrail $audit,
        private Filesystems $files,
        private TenantContextManager $tenancy,
    ) {}

    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TZ)->toDateString(), 'UTC');
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /**
     * Where the company stands: checks done on time, due now, fixes still open, certificates.
     *
     * @return array<string, int|null>
     */
    public function overview(string $companyId): array
    {
        $this->assertSee($companyId);
        $today = self::today();
        $since = $today->copy()->subDays(30)->toDateString();
        $runs = Run::query()->where('company_id', $companyId)->where('due_on', '>=', $since)->get(['status', 'job_ids']);
        $done = $runs->where('status', 'done')->count();
        $jobIds = array_values(array_unique(array_merge(...array_map(fn (Run $r): array => $r->job_ids, $runs->all()), ...[[]])));
        $open = 0;
        foreach ($jobIds === [] ? [] : $this->jobs->findMany($jobIds) as $j) {
            $open += $j->isOpen() ? 1 : 0;
        }
        $certs = Certificate::query()->where('company_id', $companyId)->whereNotNull('expires_on')->get(['expires_on']);

        return [
            'on_time_pct' => $runs->count() === 0 ? null : (int) round($done * 100 / $runs->count()),
            'missed_30' => $runs->where('status', 'missed')->count(),
            'due_now' => Checklist::query()->where('company_id', $companyId)->where('active', true)->where('next_due_on', '<=', $today->toDateString())->count(),
            'open_fixes' => $open,
            'certificates_expiring' => $certs->filter(fn (Certificate $c): bool => $c->expires_on !== null && $c->expires_on->gte($today) && $c->expires_on->lte($today->copy()->addDays(90)))->count(),
            'certificates_expired' => $certs->filter(fn (Certificate $c): bool => $c->expires_on !== null && $c->expires_on->lt($today))->count(),
        ];
    }

    /**
     * Setup's way in (ComplianceStarters): adds an industry's checks, owned by the person setting up.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function addStarters(string $companyId, array $keys): array
    {
        $have = Checklist::query()->where('company_id', $companyId)->pluck('name')->all();
        $added = [];
        foreach (array_values(array_unique($keys)) as $key) {
            $lib = Library::CHECKS[$key] ?? null;
            if ($lib === null || in_array($lib['name'], $have, true)) {
                continue;
            }
            $c = Checklist::query()->create(['company_id' => $companyId, 'name' => $lib['name'], 'place' => $lib['place'], 'every' => $lib['every'], 'items' => $lib['items'],
                'next_due_on' => self::today()->toDateString(), 'created_by' => $this->me(), 'owner_id' => $this->me()]);
            $this->audit->record('compliance.checklist.added', 'compliance_checklist', $c->id, $companyId, ['after' => ['name' => $c->name, 'every' => $c->every, 'from' => 'setup']]);
            $this->schedule($c);
            $added[] = $c->name;
        }

        return $added;
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function starterNames(array $keys): array
    {
        return array_values(array_map(fn (string $k): string => Library::CHECKS[$k]['name'], array_filter($keys, fn (string $k): bool => isset(Library::CHECKS[$k]))));
    }

    /** @return list<array{key: string, name: string, place: string|null, every: string, why: string, items: list<array<string, mixed>>}> */
    public function library(): array
    {
        $out = [];
        foreach (Library::CHECKS as $key => $c) {
            $out[] = ['key' => $key, ...$c];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function checklists(string $companyId): array
    {
        $this->assertSee($companyId);
        $rows = Checklist::query()->where('company_id', $companyId)->orderByDesc('active')->orderBy('name')->get();
        $names = $this->names(array_merge($rows->pluck('assignee_id')->all(), $rows->pluck('owner_id')->all()));
        $last = Run::query()->where('company_id', $companyId)->whereIn('checklist_id', $rows->pluck('id'))->orderByDesc('due_on')->get()->unique('checklist_id')->keyBy('checklist_id');

        return array_values($rows->map(fn (Checklist $c): array => $this->presentChecklist($c, $names, $last[$c->id] ?? null))->all());
    }

    /**
     * Adds or changes a checklist. From the library: `from` names the starter.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveChecklist(string $companyId, ?string $id, array $d): array
    {
        $this->assertManage($companyId);
        if (is_string($d['from'] ?? null)) {
            $lib = Library::CHECKS[$d['from']] ?? throw self::invalid('from', 'That ready-made check isn’t there.');
            $d += ['name' => $lib['name'], 'place' => $lib['place'], 'every' => $lib['every'], 'items' => $lib['items']];
        }
        $c = $id !== null ? $this->checklist($id) : new Checklist(['company_id' => $companyId, 'created_by' => $this->me(), 'owner_id' => $this->me()]);
        if ($c->company_id !== $companyId) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That check isn’t there, or you can’t see it.');
        }
        $fields = [];
        if (array_key_exists('name', $d)) {
            $fields['name'] = self::text($d['name'], 120) ?? throw self::invalid('name', 'Give the check a name.');
        }
        if (array_key_exists('place', $d)) {
            $fields['place'] = self::text($d['place'], 80);
        }
        if (array_key_exists('every', $d)) {
            $fields['every'] = in_array($d['every'], self::EVERY, true) ? $d['every'] : throw self::invalid('every', 'Choose how often.');
        }
        if (array_key_exists('items', $d)) {
            $fields['items'] = self::cleanItems($d['items']);
        }
        foreach (['assignee_id', 'owner_id'] as $who) {
            if (array_key_exists($who, $d)) {
                $person = is_string($d[$who]) ? $d[$who] : null;
                if ($person !== null && ! $this->people->isAssignable($person, $companyId)) {
                    throw self::invalid($who, 'Choose someone in this company.');
                }
                $fields[$who] = $person;
            }
        }
        if (array_key_exists('active', $d)) {
            $fields['active'] = (bool) $d['active'];
        }
        if (array_key_exists('starts_on', $d) && is_string($d['starts_on'])) {
            $fields['next_due_on'] = $d['starts_on'];
        } elseif (! $c->exists) {
            $fields['next_due_on'] = self::today()->toDateString();
        }
        $c->fill($fields);
        if (! $c->exists && (! isset($c->name) || $c->items === [])) {
            throw self::invalid('items', 'Add at least one thing to check.');
        }
        $new = ! $c->exists;
        $c->save();
        $this->audit->record($new ? 'compliance.checklist.added' : 'compliance.checklist.changed', 'compliance_checklist', $c->id, $companyId, ['after' => ['name' => $c->name, 'every' => $c->every]]);
        $this->schedule($c);

        return $this->presentChecklist($c, $this->names([$c->assignee_id, $c->owner_id]), null);
    }

    /**
     * Checks due now that the signed-in person may do: theirs, or anyone's.
     *
     * @return list<array<string, mixed>>
     */
    public function due(string $companyId): array
    {
        $this->assertCheck($companyId);
        $me = $this->me();
        $today = self::today();
        $rows = Checklist::query()->where('company_id', $companyId)->where('active', true)->where('next_due_on', '<=', $today->toDateString())
            ->where(fn ($q) => $q->whereNull('assignee_id')->orWhere('assignee_id', $me))->orderBy('next_due_on')->orderBy('name')->get();
        $names = $this->names($rows->pluck('assignee_id')->all());

        return array_values($rows->map(fn (Checklist $c): array => [...$this->presentChecklist($c, $names, null),
            'late' => $c->every === 'day' ? false : $c->next_due_on->lt($today), 'until' => $c->after($c->next_due_on)->subDay()->toDateString()])->all());
    }

    /**
     * Keeps a photo for a check item about to be sent.
     *
     * @return array{photo: string}
     */
    public function photo(string $companyId, UploadedFile $file): array
    {
        $this->assertCheck($companyId);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'heic'], true) || (int) $file->getSize() > 10 * 1024 * 1024) {
            throw self::invalid('file', 'Add a photo, up to 10 MB.');
        }
        $token = Str::uuid7()->toString().'.'.$ext;
        $this->disk()->putFileAs($this->photoFolder($companyId), $file, $token);

        return ['photo' => $token];
    }

    /**
     * Records a check that was done. Each failed item becomes a job to fix it.
     *
     * @param  array<string, array{answer?: mixed, note?: string|null, photo?: string|null}>  $answers  by item key
     * @return array<string, mixed>
     */
    public function submit(string $checklistId, array $answers, ?string $clientRef): array
    {
        $c = $this->checklist($checklistId);
        $this->assertCheck($c->company_id);
        $me = $this->me();
        if ($c->assignee_id !== null && $c->assignee_id !== $me && ! $this->can(Permissions::MANAGE, $c->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not yours', 'This check is given to someone else.');
        }
        if ($clientRef !== null && ($done = Run::query()->where('checklist_id', $c->id)->where('client_ref', $clientRef)->first()) instanceof Run) {
            return $this->presentRun($done); // the phone sent it twice
        }
        $due = $c->next_due_on->copy();
        if ($due->gt(self::today())) {
            throw new ProblemException(409, 'not-due', 'Done for now', 'This check is done. It’s next due '.$due->format('D j M').'.');
        }
        if (Run::query()->where('checklist_id', $c->id)->where('due_on', $due->toDateString())->exists()) {
            throw new ProblemException(409, 'already-done', 'Already done', 'Someone already did this check. It’s next due '.$c->after($due)->format('D j M').'.');
        }
        $results = [];
        $failed = [];
        foreach ($c->items as $item) {
            $a = $answers[$item['key']] ?? [];
            $answer = $a['answer'] ?? null;
            $note = self::text($a['note'] ?? null, 500);
            $photo = is_string($a['photo'] ?? null) ? basename($a['photo']) : null;
            if ($photo !== null && (preg_match('/^[0-9a-f-]{36}\.[a-z]{3,4}$/', $photo) !== 1 || ! $this->disk()->exists($this->photoFolder($c->company_id).'/'.$photo))) {
                throw self::invalid("answers.{$item['key']}.photo", 'That photo isn’t here any more. Take it again.');
            }
            [$value, $ok] = match ($item['type']) {
                'yes_no' => in_array($answer, ['yes', 'no', 'na'], true) ? [$answer, $answer !== 'no'] : throw self::invalid("answers.{$item['key']}", "Answer “{$item['label']}”."),
                'number' => is_numeric($answer) ? [(float) $answer, (! isset($item['min']) || (float) $answer >= (float) $item['min']) && (! isset($item['max']) || (float) $answer <= (float) $item['max'])]
                    : throw self::invalid("answers.{$item['key']}", "Fill in “{$item['label']}”."),
                default => [self::text($answer, 500), true],
            };
            if (($item['photo'] ?? false) === true && $photo === null && $value !== 'na') {
                throw self::invalid("answers.{$item['key']}.photo", "Take a photo for “{$item['label']}”.");
            }
            $row = ['key' => $item['key'], 'label' => $item['label'], 'type' => $item['type'], 'answer' => $value, 'unit' => $item['unit'] ?? null, 'ok' => $ok, 'note' => $note,
                'photo' => $photo !== null ? $this->photoFolder($c->company_id).'/'.$photo : null];
            $results[] = $row;
            if (! $ok) {
                $failed[] = $row;
            }
        }
        $run = Run::query()->create(['company_id' => $c->company_id, 'checklist_id' => $c->id, 'checklist_name' => $c->name, 'due_on' => $due->toDateString(), 'status' => 'done',
            'results' => $results, 'failed' => count($failed), 'done_by' => $me, 'done_at' => Carbon::now(), 'client_ref' => $clientRef]);
        $jobIds = [];
        foreach (array_slice($failed, 0, 10) as $f) {
            $answerText = $f['type'] === 'number' ? self::num($f['answer']).($f['unit'] !== null ? " {$f['unit']}" : '') : 'No';
            $job = $this->jobs->createJob($c->company_id, null, mb_substr("Fix: {$f['label']} ({$c->name}".($c->place !== null ? ", {$c->place}" : '').')', 0, 200),
                "Found in the {$c->name} check on ".Carbon::now(self::TZ)->format('D j M Y, H:i').": {$answerText}.".($f['note'] !== null ? "\nNote: {$f['note']}" : ''),
                $f['type'] === 'number' ? 'high' : 'normal', null, $c->owner_id ?? $c->created_by, 'compliance', $run->id, "Check {$c->name}", true);
            $jobIds[] = $job->id;
        }
        $run->forceFill(['job_ids' => $jobIds])->save();
        $c->forceFill(['next_due_on' => $c->after($due)->toDateString()])->save();
        $this->schedule($c);
        if ($failed !== [] && ($c->owner_id ?? $c->created_by) !== null && ($c->owner_id ?? $c->created_by) !== $me) {
            $this->tell([(string) ($c->owner_id ?? $c->created_by)], new ComplianceNews('failed', $c->name, count($failed), null));
        }
        $this->audit->record('compliance.check.done', 'compliance_run', $run->id, $c->company_id, ['after' => ['checklist' => $c->name, 'failed' => count($failed)]]);

        return $this->presentRun($run);
    }

    /** @return list<array<string, mixed>> */
    public function runs(string $companyId, ?string $checklistId): array
    {
        $this->assertSee($companyId);
        $rows = Run::query()->where('company_id', $companyId)->when($checklistId !== null, fn ($q) => $q->where('checklist_id', $checklistId))
            ->orderByDesc('due_on')->orderByDesc('done_at')->limit(200)->get();
        $names = $this->names($rows->pluck('done_by')->all());

        return array_values($rows->map(fn (Run $r): array => ['id' => $r->id, 'checklist_id' => $r->checklist_id, 'checklist' => $r->checklist_name, 'due_on' => $r->due_on->toDateString(),
            'status' => $r->status, 'failed' => $r->failed, 'done_by' => $r->done_by !== null ? ($names[$r->done_by] ?? 'Someone') : null, 'done_at' => $r->done_at?->toIso8601String()])->all());
    }

    /** @return array<string, mixed> */
    public function run(string $id): array
    {
        $r = Run::query()->find($id);
        if (! $r instanceof Run || ! $this->canSee($r->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That record isn’t there, or you can’t see it.');
        }

        return $this->presentRun($r);
    }

    /** @return list<array<string, mixed>> */
    public function certificates(string $companyId): array
    {
        $this->assertSee($companyId);
        $rows = Certificate::query()->where('company_id', $companyId)->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('name')->get();
        $names = $this->names($rows->pluck('owner_id')->all());

        return array_values($rows->map(fn (Certificate $c): array => $this->presentCertificate($c, $names))->all());
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveCertificate(string $companyId, ?string $id, array $d): array
    {
        $this->assertManage($companyId);
        $c = $id !== null ? $this->certificate($id) : new Certificate(['company_id' => $companyId, 'created_by' => $this->me(), 'owner_id' => $this->me()]);
        if ($c->company_id !== $companyId) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That certificate isn’t there, or you can’t see it.');
        }
        $f = array_intersect_key($d, array_flip(['name', 'kind', 'reference', 'issued_by', 'issued_on', 'expires_on', 'alert_days', 'owner_id']));
        if (isset($f['kind']) && ! isset(Library::CERTIFICATE_KINDS[$f['kind']])) {
            throw self::invalid('kind', 'Choose what kind of certificate it is.');
        }
        if (isset($f['alert_days']) && ! in_array((int) $f['alert_days'], self::ALERT_CHOICES, true)) {
            throw self::invalid('alert_days', 'Choose 1, 2 or 3 months before.');
        }
        if (isset($f['owner_id']) && is_string($f['owner_id']) && ! $this->people->isAssignable($f['owner_id'], $companyId)) {
            throw self::invalid('owner_id', 'Choose someone in this company.');
        }
        $before = $c->expires_on?->toDateString();
        $c->fill($f);
        if (! isset($c->name) || trim((string) $c->name) === '') {
            $c->name = Library::CERTIFICATE_KINDS[$c->kind] ?? 'Certificate';
        }
        $issued = $c->issued_on?->toDateString();
        $expires = $c->expires_on?->toDateString();
        if ($issued !== null && $expires !== null && $expires < $issued) {
            throw self::invalid('expires_on', 'The expiry date must be after the date it was issued.');
        }
        if ($c->exists && $before !== $expires) {
            $this->closeJob($c); // a new expiry date starts the alerts again
            $c->alerts_done = [];
        }
        $new = ! $c->exists;
        $c->save();
        $this->audit->record($new ? 'compliance.certificate.added' : 'compliance.certificate.changed', 'compliance_certificate', $c->id, $companyId, ['after' => ['name' => $c->name, 'expires_on' => $expires]]);
        $this->checkCertificate($c);

        return $this->presentCertificate($c, $this->names([$c->owner_id]));
    }

    /** @return array<string, mixed> */
    public function attach(string $id, UploadedFile $file): array
    {
        $c = $this->certificate($id);
        $this->assertManage($c->company_id);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) || (int) $file->getSize() > 20 * 1024 * 1024) {
            throw self::invalid('file', 'Add the certificate as a PDF or photo, up to 20 MB.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/%s/compliance/certificates/%s.%s', $context->groupId, $c->company_id, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));
        $c->fill(['file_path' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 160)])->save();
        $this->audit->record('compliance.certificate.file', 'compliance_certificate', $c->id, $c->company_id, ['after' => ['file' => $c->file_name]]);

        return $this->presentCertificate($c, $this->names([$c->owner_id]));
    }

    /** A file behind a signed link: it must be in the caller's group. */
    public function filePath(string $path, string $groupId): string
    {
        if ($groupId === '' || ! str_starts_with($path, $groupId.'/') || str_contains($path, '..') || ! $this->disk()->exists($path)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That file isn’t there.');
        }

        return $path;
    }

    /**
     * The morning run: missed checks, and certificates to renew.
     *
     * @param  list<string>  $ids
     */
    public function runDue(array $ids): int
    {
        $n = 0;
        foreach (Checklist::query()->whereIn('id', $ids)->get() as $c) {
            $n += $this->checkMissed($c);
        }
        foreach (Certificate::query()->whereIn('id', $ids)->get() as $cert) {
            $n += $this->checkCertificate($cert);
        }

        return $n;
    }

    private function checkMissed(Checklist $c): int
    {
        $today = self::today();
        $missed = 0;
        while ($c->active && $c->after($c->next_due_on)->lte($today) && $missed < 31) {
            $due = $c->next_due_on->copy();
            if (! Run::query()->where('checklist_id', $c->id)->where('due_on', $due->toDateString())->exists()) {
                Run::query()->create(['company_id' => $c->company_id, 'checklist_id' => $c->id, 'checklist_name' => $c->name, 'due_on' => $due->toDateString(), 'status' => 'missed']);
                $missed++;
            }
            $c->next_due_on = $c->after($due);
        }
        $c->save();
        if ($missed > 0 && ($c->owner_id ?? $c->created_by) !== null) {
            $this->tell([(string) ($c->owner_id ?? $c->created_by)], new ComplianceNews('missed', $c->name, $missed, null));
        }
        $this->schedule($c);

        return $missed;
    }

    private function checkCertificate(Certificate $c): int
    {
        $today = self::today();
        $n = 0;
        $expires = $c->expires_on;
        $done = $c->alerts_done;
        if ($expires !== null) {
            $left = (int) $today->diffInDays($expires, false);
            $key = $expires->toDateString();
            if ($left <= $c->alert_days && ! in_array("job:{$key}", $done, true)) {
                if ($c->job_id === null) {
                    $job = $this->jobs->createJob($c->company_id, null, mb_substr("Renew: {$c->name}", 0, 200),
                        "{$c->name}".($c->reference !== null ? " ({$c->reference})" : '').' expires on '.$expires->format('j F Y').'. Renew it, then add the new certificate in Compliance.',
                        $left < 14 ? 'high' : 'normal', null, $c->owner_id ?? $c->created_by, 'compliance', $c->id, "Certificate {$c->name}", true);
                    $c->job_id = $job->id;
                }
                $done[] = "job:{$key}";
                $this->tellOwner($c, $left);
                $n++;
            }
            foreach ([14, 0] as $days) {
                if ($left <= $days && $left >= -3 && ! in_array("remind:{$key}:{$days}", $done, true)) {
                    $done[] = "remind:{$key}:{$days}";
                    $this->tellOwner($c, $left);
                    $n++;
                }
            }
        }
        if ($done !== $c->alerts_done || $c->isDirty()) {
            $c->forceFill(['alerts_done' => array_values(array_slice($done, -20))])->save();
        }
        $this->scheduleCertificate($c);

        return $n;
    }

    private function tellOwner(Certificate $c, int $left): void
    {
        $to = array_values(array_unique(array_filter([$c->owner_id ?? $c->created_by, ...$this->people->withRole('company_owner', $c->company_id)], 'is_string')));
        $this->tell($to, new ComplianceNews($left < 0 ? 'cert_expired' : 'cert_due', $c->name, $left, $c->expires_on?->format('j M Y')), $c->company_id);
    }

    /** @param list<string> $to */
    private function tell(array $to, ComplianceNews $news, ?string $companyId = null): void
    {
        $this->people->notify($to, $news->withBrand($this->organisations->mailBrand($companyId)));
    }

    private function closeJob(Certificate $c): void
    {
        if ($c->job_id !== null) {
            $this->jobs->complete($c->job_id, true);
            $c->job_id = null;
        }
    }

    private function schedule(Checklist $c): void
    {
        if (! $c->active) {
            Due::query()->where('item_id', $c->id)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $c->id], ['group_id' => $context->groupId, 'remind_on' => $c->after($c->next_due_on)->toDateString()]);
    }

    private function scheduleCertificate(Certificate $c): void
    {
        $e = $c->expires_on;
        if ($e === null) {
            Due::query()->where('item_id', $c->id)->delete();

            return;
        }
        $key = $e->toDateString();
        $next = null;
        foreach (['job' => $c->alert_days, '14' => 14, '0' => 0] as $tag => $days) {
            $mark = $tag === 'job' ? "job:{$key}" : "remind:{$key}:{$days}";
            if (! in_array($mark, $c->alerts_done, true)) {
                $on = $e->copy()->subDays($days);
                $next = $next === null || $on->lt($next) ? $on : $next;
            }
        }
        if ($next === null) {
            Due::query()->where('item_id', $c->id)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $c->id], ['group_id' => $context->groupId, 'remind_on' => ($next->lt(self::today()) ? self::today() : $next)->toDateString()]);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function presentChecklist(Checklist $c, array $names, ?Run $last): array
    {
        return ['id' => $c->id, 'company_id' => $c->company_id, 'name' => $c->name, 'place' => $c->place, 'items' => $c->items, 'every' => $c->every,
            'assignee_id' => $c->assignee_id, 'assignee' => $c->assignee_id !== null ? ($names[$c->assignee_id] ?? null) : null,
            'owner_id' => $c->owner_id, 'owner' => $c->owner_id !== null ? ($names[$c->owner_id] ?? null) : null, 'next_due_on' => $c->next_due_on->toDateString(), 'active' => $c->active,
            'last' => $last !== null ? ['status' => $last->status, 'due_on' => $last->due_on->toDateString(), 'failed' => $last->failed] : null];
    }

    /** @return array<string, mixed> */
    private function presentRun(Run $r): array
    {
        $names = $this->names([$r->done_by]);
        $jobs = [];
        foreach ($r->job_ids === [] ? [] : $this->jobs->findMany($r->job_ids) as $j) {
            $jobs[] = ['id' => $j->id, 'reference' => $j->reference, 'title' => $j->title, 'open' => $j->isOpen()];
        }

        return ['id' => $r->id, 'checklist_id' => $r->checklist_id, 'checklist' => $r->checklist_name, 'due_on' => $r->due_on->toDateString(), 'status' => $r->status, 'failed' => $r->failed,
            'done_by' => $r->done_by !== null ? ($names[$r->done_by] ?? 'Someone') : null, 'done_at' => $r->done_at?->toIso8601String(), 'jobs' => $jobs,
            'results' => array_map(fn (array $x): array => [...$x, 'photo' => is_string($x['photo'] ?? null) ? $this->signed($x['photo']) : null], $r->results)];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function presentCertificate(Certificate $c, array $names): array
    {
        $left = $c->expires_on !== null ? (int) self::today()->diffInDays($c->expires_on, false) : null;

        return ['id' => $c->id, 'company_id' => $c->company_id, 'name' => $c->name, 'kind' => $c->kind, 'kind_label' => Library::CERTIFICATE_KINDS[$c->kind] ?? 'Other',
            'reference' => $c->reference, 'issued_by' => $c->issued_by, 'issued_on' => $c->issued_on?->toDateString(), 'expires_on' => $c->expires_on?->toDateString(), 'days_left' => $left,
            'state' => $left === null ? 'no_expiry' : ($left < 0 ? 'expired' : ($left <= $c->alert_days ? 'renew' : 'ok')), 'alert_days' => $c->alert_days,
            'owner_id' => $c->owner_id, 'owner' => $c->owner_id !== null ? ($names[$c->owner_id] ?? null) : null, 'job_id' => $c->job_id,
            'file' => $c->file_path !== null ? ['name' => $c->file_name, 'url' => $this->signed($c->file_path)] : null];
    }

    private function signed(string $path): string
    {
        return URL::temporarySignedRoute('api.v1.compliance.file', now()->addMinutes(30), ['p' => $path]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function cleanItems(mixed $items): array
    {
        if (! is_array($items) || $items === [] || count($items) > 40) {
            throw self::invalid('items', 'Add between 1 and 40 things to check.');
        }
        $out = [];
        $keys = [];
        foreach (array_values($items) as $i => $it) {
            $label = is_array($it) ? self::text($it['label'] ?? null, 160) : null;
            $type = is_array($it) && in_array($it['type'] ?? 'yes_no', ['yes_no', 'number', 'text'], true) ? (string) ($it['type'] ?? 'yes_no') : 'yes_no';
            if ($label === null) {
                throw self::invalid("items.{$i}.label", 'Every item needs words.');
            }
            $key = is_string($it['key'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $it['key']) === 1 ? $it['key'] : 'item_'.($i + 1);
            while (in_array($key, $keys, true)) {
                $key .= '_'.($i + 1);
            }
            $keys[] = $key;
            $row = ['key' => $key, 'label' => $label, 'type' => $type];
            if ($type === 'number') {
                foreach (['min', 'max'] as $b) {
                    if (isset($it[$b]) && is_numeric($it[$b])) {
                        $row[$b] = (float) $it[$b];
                    }
                }
                if (isset($row['min'], $row['max']) && $row['min'] > $row['max']) {
                    throw self::invalid("items.{$i}.max", 'The highest allowed can’t be below the lowest.');
                }
                $row['unit'] = self::text($it['unit'] ?? null, 12);
            }
            if (($it['photo'] ?? false) === true) {
                $row['photo'] = true;
            }
            $out[] = $row;
        }

        return $out;
    }

    private function checklist(string $id): Checklist
    {
        $c = Checklist::query()->find($id);
        if (! $c instanceof Checklist || ! ($this->canSee($c->company_id) || $this->can(Permissions::CHECK, $c->company_id))) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That check isn’t there, or you can’t see it.');
        }

        return $c;
    }

    private function certificate(string $id): Certificate
    {
        $c = Certificate::query()->find($id);
        if (! $c instanceof Certificate || ! $this->canSee($c->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That certificate isn’t there, or you can’t see it.');
        }

        return $c;
    }

    private function photoFolder(string $companyId): string
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return sprintf('%s/%s/compliance/photos', $context->groupId, $companyId);
    }

    /**
     * @param  array<mixed>  $ids
     * @return array<string, string>
     */
    private function names(array $ids): array
    {
        $only = [];
        foreach ($ids as $id) {
            if (is_string($id)) {
                $only[$id] = $id;
            }
        }

        return $only === [] ? [] : $this->people->names(array_values($only));
    }

    private function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    private function canSee(string $companyId): bool
    {
        return $this->can(Permissions::VIEW, $companyId) || $this->can(Permissions::MANAGE, $companyId);
    }

    private function assertSee(string $companyId): void
    {
        if (! $this->canSee($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see compliance records for this company.');
        }
    }

    private function assertManage(string $companyId): void
    {
        if (! $this->can(Permissions::MANAGE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t set up compliance for this company.');
        }
    }

    private function assertCheck(string $companyId): void
    {
        if (! $this->can(Permissions::CHECK, $companyId) && ! $this->can(Permissions::MANAGE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t do checks in this company.');
        }
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    private static function num(mixed $v): string
    {
        $f = is_numeric($v) ? (float) $v : 0.0;

        return rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
    }

    private static function text(mixed $v, int $max): ?string
    {
        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
