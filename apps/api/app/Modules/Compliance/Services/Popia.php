<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Compliance\Models\Activity;
use App\Modules\Compliance\Models\Breach;
use App\Modules\Compliance\Models\Due;
use App\Modules\Compliance\Models\PopiaRequest;
use App\Modules\Compliance\Models\Profile;
use App\Modules\Compliance\Notifications\PopiaNews;
use App\Modules\Compliance\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Carbon;

/**
 * POPIA records (Sprint 44B, ADR-0125). Each company is its own responsible
 * party: an Information Officer registered with the Information Regulator,
 * a register of how it uses personal information, requests from people
 * answered within 30 days (extendable once by 30 under PAIA s26), and
 * security compromises reported to the Regulator through its eServices
 * portal and to the people affected (s22). This keeps the record; the
 * reports themselves are made on the Regulator's portal.
 */
final readonly class Popia
{
    public const REGULATOR_PORTAL = 'https://eservices.inforegulator.org.za';

    public const KINDS = ['contact' => 'Contact details', 'identity' => 'ID numbers', 'financial' => 'Bank and pay details', 'employment' => 'Employment records',
        'health' => 'Health information', 'children' => 'Information about children', 'biometric' => 'Fingerprints or photos for access', 'location' => 'Location',
        'criminal' => 'Criminal records', 'beliefs' => 'Religion, beliefs or union membership', 'other' => 'Other'];

    /** Special personal information (s26) and children's information (s34): processed only on the grounds POPIA allows. */
    public const SPECIAL = ['health', 'children', 'biometric', 'criminal', 'beliefs'];

    public const BASES = ['consent' => 'They agreed', 'contract' => 'Needed for a contract with them', 'legal' => 'The law requires it', 'legitimate' => 'A legitimate interest of the business',
        'vital' => 'To protect their life or health', 'public' => 'A public duty'];

    public const REQUEST_KINDS = ['access' => 'See what we hold', 'correction' => 'Correct it', 'deletion' => 'Delete it', 'objection' => 'Stop using it', 'paia' => 'Records under PAIA'];

    /** Ways most businesses use personal information, suggested from the modules a company has on. */
    public const STARTERS = [
        'staff' => ['module' => null, 'name' => 'Staff records and payroll', 'purpose' => 'Employing people, paying them and meeting SARS, UIF and labour law duties.',
            'people' => 'Staff and former staff', 'kinds' => ['contact', 'identity', 'financial', 'employment', 'health'], 'basis' => 'legal', 'kept_for' => '5 years after they leave (BCEA, Tax Administration Act)',
            'safeguards' => 'Only HR and payroll can see it; signed-in access with two-step sign-in'],
        'clients' => ['module' => null, 'name' => 'Client details and work', 'purpose' => 'Doing the work clients ask for, quoting, invoicing and keeping them up to date.',
            'people' => 'Clients and their contact people', 'kinds' => ['contact'], 'basis' => 'contract', 'kept_for' => '5 years after the last invoice (Tax Administration Act)',
            'safeguards' => 'Only people in the company see their clients'],
        'messages' => ['module' => null, 'name' => 'Emails and WhatsApp messages', 'purpose' => 'Answering enquiries and requests.', 'people' => 'People who contact us',
            'kinds' => ['contact'], 'basis' => 'legitimate', 'kept_for' => 'As long as the conversation is useful, then as the retention settings say', 'safeguards' => 'Only the team handling the inbox'],
        'expenses' => ['module' => 'expenses', 'name' => 'Expense claims', 'purpose' => 'Paying staff back for what they spent for work.', 'people' => 'Staff',
            'kinds' => ['financial'], 'basis' => 'contract', 'kept_for' => '5 years (Tax Administration Act)', 'safeguards' => 'The claimant, approvers and finance only'],
        'leave' => ['module' => 'leave', 'name' => 'Leave and sick notes', 'purpose' => 'Managing leave as the BCEA requires.', 'people' => 'Staff',
            'kinds' => ['employment', 'health'], 'basis' => 'legal', 'kept_for' => '3 years (BCEA)', 'safeguards' => 'Sick notes only seen by HR'],
        'bookings' => ['module' => 'bookings', 'name' => 'Online bookings', 'purpose' => 'Booking appointments and reminding people.', 'people' => 'People who book',
            'kinds' => ['contact'], 'basis' => 'contract', 'kept_for' => '1 year after the booking', 'safeguards' => 'Staff see only what the booking needs'],
        'cctv' => ['module' => null, 'name' => 'Cameras and access control', 'purpose' => 'Keeping people and the premises safe.', 'people' => 'Staff and visitors',
            'kinds' => ['biometric', 'location'], 'basis' => 'legitimate', 'kept_for' => '30 days unless needed for an incident', 'safeguards' => 'Recordings locked; signs at the entrance'],
    ];

    public function __construct(
        private Access $access,
        private AuthFactory $auth,
        private People $people,
        private Jobs $jobs,
        private Organisations $organisations,
        private AuditTrail $audit,
        private ModuleSwitches $modules,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * Where the company stands on POPIA, with what's still to do.
     *
     * @return array<string, mixed>
     */
    public function overview(string $companyId): array
    {
        $this->assertManage($companyId);
        $p = $this->profile($companyId);
        $names = $this->names(array_merge([$p->officer_id], $p->deputy_ids));
        $activities = Activity::query()->where('company_id', $companyId)->count();
        $open = PopiaRequest::query()->where('company_id', $companyId)->where('status', 'open')->get(['due_on']);
        $today = Checks::today();
        $breachesOpen = Breach::query()->where('company_id', $companyId)->where(fn ($q) => $q->whereNull('regulator_at')->orWhereNull('people_told_at'))->count();
        $todo = array_values(array_filter([
            $p->officer_id === null ? 'Name your Information Officer.' : null,
            $p->officer_id !== null && $p->registered_on === null ? 'Register the Information Officer with the Information Regulator.' : null,
            $activities === 0 ? 'Fill in how you use personal information (start from the suggestions).' : null,
            $p->paia_manual_on === null ? 'Publish your PAIA manual and note when it was updated.' : null,
            $breachesOpen > 0 ? 'Finish reporting a security compromise.' : null,
        ]));

        return ['profile' => ['officer_id' => $p->officer_id, 'officer' => $p->officer_id !== null ? ($names[$p->officer_id] ?? null) : null,
            'deputies' => array_values(array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? 'Someone'], $p->deputy_ids)),
            'registered_on' => $p->registered_on?->toDateString(), 'registration_ref' => $p->registration_ref, 'paia_manual_on' => $p->paia_manual_on?->toDateString(), 'paia_manual_url' => $p->paia_manual_url],
            'activities' => $activities, 'requests_open' => $open->count(), 'requests_late' => $open->filter(fn (PopiaRequest $r): bool => $r->due_on->lt($today))->count(),
            'breaches_open' => $breachesOpen, 'todo' => $todo, 'portal' => self::REGULATOR_PORTAL];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveProfile(string $companyId, array $d): array
    {
        $this->assertManage($companyId);
        $p = $this->profile($companyId);
        $deputies = array_values(array_unique(array_filter((array) ($d['deputy_ids'] ?? []), 'is_string')));
        foreach (['officer_id' => array_filter([$d['officer_id'] ?? null], 'is_string'), 'deputy_ids' => $deputies] as $field => $ids) {
            foreach ($ids as $who) {
                if (! $this->people->isAssignable($who, $companyId)) {
                    throw self::invalid($field, 'Choose someone in this company.');
                }
            }
        }
        if (array_key_exists('deputy_ids', $d)) {
            $d['deputy_ids'] = $deputies;
        }
        $p->fill(array_intersect_key($d, array_flip(['officer_id', 'deputy_ids', 'registered_on', 'registration_ref', 'paia_manual_on', 'paia_manual_url'])));
        $changed = array_keys($p->getDirty());
        $p->save();
        if ($changed !== []) {
            $this->audit->record('compliance.popia.profile', 'popia_profile', $p->id, $companyId, ['after' => array_intersect_key($p->getAttributes(), array_flip($changed))]);
        }

        return $this->overview($companyId);
    }

    /** @return array{activities: list<array<string, mixed>>, suggestions: list<array<string, mixed>>} */
    public function register(string $companyId): array
    {
        $this->assertManage($companyId);
        $rows = Activity::query()->where('company_id', $companyId)->orderBy('name')->get();
        $names = $this->names($rows->pluck('owner_id')->all());
        $have = $rows->pluck('name')->all();
        $suggest = [];
        foreach (self::STARTERS as $key => $s) {
            if (! in_array($s['name'], $have, true) && ($s['module'] === null || $this->modules->isOn($s['module'], $companyId))) {
                $suggest[] = ['key' => $key, 'name' => $s['name'], 'purpose' => $s['purpose'], 'people' => $s['people']];
            }
        }

        return ['activities' => array_values($rows->map(fn (Activity $a): array => $this->presentActivity($a, $names))->all()), 'suggestions' => $suggest];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveActivity(string $companyId, ?string $id, array $d): array
    {
        $this->assertManage($companyId);
        if (is_string($d['from'] ?? null)) {
            $s = self::STARTERS[$d['from']] ?? throw self::invalid('from', 'That suggestion isn’t there.');
            unset($s['module']);
            $d += $s;
        }
        $a = $id !== null ? $this->activity($id) : new Activity(['company_id' => $companyId, 'owner_id' => $this->me()]);
        if ($a->company_id !== $companyId) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That isn’t in the register.');
        }
        $f = array_intersect_key($d, array_flip(['name', 'purpose', 'people', 'kinds', 'basis', 'shared_with', 'outside_sa', 'kept_for', 'safeguards', 'owner_id', 'reviewed_on']));
        if (isset($f['kinds'])) {
            $f['kinds'] = array_values(array_intersect(array_map('strval', (array) $f['kinds']), array_keys(self::KINDS)));
        }
        if (isset($f['basis']) && ! isset(self::BASES[$f['basis']])) {
            throw self::invalid('basis', 'Choose why you may use it.');
        }
        $a->fill($f);
        foreach (['name' => 'Name it.', 'purpose' => 'Say what it’s for.', 'people' => 'Say whose information it is.', 'basis' => 'Choose why you may use it.'] as $k => $msg) {
            if (! is_string($a->getAttribute($k)) || trim((string) $a->getAttribute($k)) === '') {
                throw self::invalid($k, $msg);
            }
        }
        $new = ! $a->exists;
        $a->reviewed_on ??= Checks::today();
        $a->save();
        $this->audit->record($new ? 'compliance.popia.activity_added' : 'compliance.popia.activity_changed', 'popia_activity', $a->id, $companyId, ['after' => ['name' => $a->name]]);

        return $this->presentActivity($a, $this->names([$a->owner_id]));
    }

    /** @return list<array<string, mixed>> */
    public function requests(string $companyId): array
    {
        $this->assertManage($companyId);
        $rows = PopiaRequest::query()->where('company_id', $companyId)->orderByRaw("status = 'open' desc")->orderBy('due_on')->limit(300)->get();

        return array_values($rows->map(fn (PopiaRequest $r): array => $this->presentRequest($r))->all());
    }

    /**
     * Logs a request. A job goes to the Information Officer; reminders come a week before it's due and on the day.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function addRequest(string $companyId, array $d): array
    {
        $this->assertManage($companyId);
        $kind = isset(self::REQUEST_KINDS[$d['kind'] ?? '']) ? (string) $d['kind'] : throw self::invalid('kind', 'Choose what they’re asking for.');
        $received = Carbon::parse((string) $d['received_on'], 'UTC');
        if ($received->gt(Checks::today())) {
            throw self::invalid('received_on', 'The date can’t be in the future.');
        }
        $r = PopiaRequest::query()->create(['company_id' => $companyId, 'kind' => $kind, 'requester' => self::text($d['requester'] ?? null, 160) ?? throw self::invalid('requester', 'Who is asking?'),
            'contact' => self::text($d['contact'] ?? null, 160), 'details' => self::text($d['details'] ?? null, 4000), 'received_on' => $received->toDateString(),
            'due_on' => $received->copy()->addDays(30)->toDateString(), 'created_by' => $this->me()]);
        $officer = $this->profile($companyId)->officer_id ?? $this->me();
        $job = $this->jobs->createJob($companyId, null, mb_substr('Answer by '.$r->due_on->format('j M').': '.self::REQUEST_KINDS[$kind].' request from '.$r->requester, 0, 200),
            "Received {$r->received_on->format('j F Y')}. Answer within 30 days (by {$r->due_on->format('j F Y')}); the time can be extended once, by up to 30 days, if you tell them why before it runs out.",
            'high', null, $officer, 'compliance', $r->id, 'POPIA request', true);
        $r->forceFill(['job_id' => $job->id])->save();
        $this->schedule($r);
        $this->audit->record('compliance.popia.request_logged', 'popia_request', $r->id, $companyId, ['after' => ['kind' => $kind]]);

        return $this->presentRequest($r);
    }

    /** @return array<string, mixed> */
    public function extend(string $id, string $reason): array
    {
        $r = $this->request($id);
        if ($r->status !== 'open' || $r->extended_reason !== null) {
            throw new ProblemException(409, 'cant-extend', 'Can’t extend', 'The time to answer can only be extended once, while the request is open.');
        }
        if ($r->due_on->lt(Checks::today())) {
            throw new ProblemException(409, 'too-late', 'Too late to extend', 'The 30 days have passed. Extensions must be given before they run out.');
        }
        $r->fill(['extended_reason' => mb_substr($reason, 0, 300), 'due_on' => $r->due_on->copy()->addDays(30)->toDateString(), 'alerts_done' => []])->save();
        $this->schedule($r);
        $this->audit->record('compliance.popia.request_extended', 'popia_request', $r->id, $r->company_id, ['after' => ['due_on' => $r->due_on->toDateString()]]);

        return $this->presentRequest($r);
    }

    /** @return array<string, mixed> */
    public function close(string $id, string $status, string $outcome): array
    {
        $r = $this->request($id);
        if ($r->status !== 'open') {
            throw new ProblemException(409, 'closed', 'Already closed', 'This request is already answered.');
        }
        $r->fill(['status' => $status === 'refused' ? 'refused' : 'done', 'outcome' => mb_substr($outcome, 0, 4000), 'closed_by' => $this->me(), 'closed_at' => Carbon::now()])->save();
        if ($r->job_id !== null) {
            $this->jobs->complete($r->job_id, true);
        }
        Due::query()->where('item_id', $r->id)->delete();
        $this->audit->record('compliance.popia.request_closed', 'popia_request', $r->id, $r->company_id, ['after' => ['status' => $r->status]]);

        return $this->presentRequest($r);
    }

    /** @return list<array<string, mixed>> */
    public function breaches(string $companyId): array
    {
        $this->assertManage($companyId);

        return array_values(Breach::query()->where('company_id', $companyId)->orderByDesc('found_at')->limit(100)->get()->map(fn (Breach $b): array => $this->presentBreach($b))->all());
    }

    /**
     * Records a security compromise. Reporting is required whatever the risk: a job goes to the
     * Information Officer straight away, and the owners are told.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function addBreach(string $companyId, array $d): array
    {
        $this->assertManage($companyId);
        $found = Carbon::parse((string) ($d['found_at'] ?? 'now'));
        if ($found->gt(Carbon::now()->addMinutes(5))) {
            throw self::invalid('found_at', 'When it was found can’t be in the future.');
        }
        $b = Breach::query()->create(['company_id' => $companyId, 'found_at' => $found, 'what_happened' => self::text($d['what_happened'] ?? null, 4000) ?? throw self::invalid('what_happened', 'Say what happened.'),
            'kinds' => array_values(array_intersect(array_map('strval', (array) ($d['kinds'] ?? [])), array_keys(self::KINDS))),
            'people_affected' => is_numeric($d['people_affected'] ?? null) ? max(0, (int) $d['people_affected']) : null, 'contained' => self::text($d['contained'] ?? null, 4000), 'created_by' => $this->me()]);
        $officer = $this->profile($companyId)->officer_id ?? $this->me();
        $job = $this->jobs->createJob($companyId, null, 'Report a security compromise to the Information Regulator and the people affected',
            'Found '.$b->found_at->setTimezone(Checks::TZ)->format('j F Y, H:i').". Report it as soon as reasonably possible on the Regulator's eServices portal (".self::REGULATOR_PORTAL.'), then tell the people affected in writing. Record both in Compliance → POPIA.',
            'urgent', null, $officer, 'compliance', $b->id, 'Security compromise', true);
        $b->forceFill(['job_id' => $job->id])->save();
        $to = array_values(array_unique(array_filter([$officer, ...$this->people->withRole('company_owner', $companyId)], 'is_string')));
        $this->people->notify($to, (new PopiaNews('breach', null, null))->withBrand($this->organisations->mailBrand($companyId)));
        $this->audit->record('compliance.popia.breach_recorded', 'popia_breach', $b->id, $companyId, ['after' => ['people_affected' => $b->people_affected]]);

        return $this->presentBreach($b);
    }

    /**
     * Notes that the Regulator was told (with its reference) or the people affected were.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function updateBreach(string $id, array $d): array
    {
        $b = Breach::query()->find($id);
        if (! $b instanceof Breach || ! $this->can($b->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That record isn’t there, or you can’t see it.');
        }
        if (($d['regulator'] ?? false) === true) {
            $b->fill(['regulator_at' => Carbon::now(), 'regulator_ref' => self::text($d['regulator_ref'] ?? null, 60) ?? throw self::invalid('regulator_ref', 'Add the reference the portal gave you.')]);
        }
        if (($d['people_told'] ?? false) === true) {
            $b->fill(['people_told_at' => Carbon::now(), 'people_told_how' => self::text($d['people_told_how'] ?? null, 160) ?? throw self::invalid('people_told_how', 'Say how they were told (email, letter, website).')]);
        }
        if (array_key_exists('contained', $d)) {
            $b->contained = self::text($d['contained'], 4000);
        }
        $b->save();
        if ($b->regulator_at !== null && $b->people_told_at !== null && $b->job_id !== null) {
            $this->jobs->complete($b->job_id, true);
        }
        $this->audit->record('compliance.popia.breach_updated', 'popia_breach', $b->id, $b->company_id, ['after' => ['regulator' => $b->regulator_at !== null, 'people_told' => $b->people_told_at !== null]]);

        return $this->presentBreach($b);
    }

    /**
     * The morning run's part for requests: a week before they're due, and on the day.
     *
     * @param  list<string>  $ids
     */
    public function runDue(array $ids): int
    {
        $n = 0;
        $today = Checks::today();
        foreach (PopiaRequest::query()->whereIn('id', $ids)->where('status', 'open')->get() as $r) {
            $left = (int) $today->diffInDays($r->due_on, false);
            $done = $r->alerts_done;
            foreach ([7, 0] as $days) {
                $mark = "{$r->due_on->toDateString()}:{$days}";
                if ($left <= $days && ! in_array($mark, $done, true)) {
                    $done[] = $mark;
                    $to = array_values(array_filter([$this->profile($r->company_id)->officer_id ?? $r->created_by], 'is_string'));
                    $this->people->notify($to, (new PopiaNews('request_due', $r->requester, $left))->withBrand($this->organisations->mailBrand($r->company_id)));
                    $n++;
                }
            }
            $r->forceFill(['alerts_done' => $done])->save();
            $this->schedule($r);
        }

        return $n;
    }

    private function schedule(PopiaRequest $r): void
    {
        $next = null;
        foreach ([7, 0] as $days) {
            if (! in_array("{$r->due_on->toDateString()}:{$days}", $r->alerts_done, true)) {
                $on = $r->due_on->copy()->subDays($days);
                $next = $next === null || $on->lt($next) ? $on : $next;
            }
        }
        if ($next === null || $r->status !== 'open') {
            Due::query()->where('item_id', $r->id)->delete();

            return;
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        Due::query()->updateOrCreate(['item_id' => $r->id], ['group_id' => $context->groupId, 'remind_on' => ($next->lt(Checks::today()) ? Checks::today() : $next)->toDateString()]);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function presentActivity(Activity $a, array $names): array
    {
        return ['id' => $a->id, 'name' => $a->name, 'purpose' => $a->purpose, 'people' => $a->people, 'kinds' => $a->kinds,
            'kind_labels' => array_values(array_map(fn (string $k): string => self::KINDS[$k] ?? $k, $a->kinds)), 'special' => array_values(array_intersect($a->kinds, self::SPECIAL)) !== [],
            'basis' => $a->basis, 'basis_label' => self::BASES[$a->basis] ?? $a->basis, 'shared_with' => $a->shared_with, 'outside_sa' => $a->outside_sa, 'kept_for' => $a->kept_for,
            'safeguards' => $a->safeguards, 'owner_id' => $a->owner_id, 'owner' => $a->owner_id !== null ? ($names[$a->owner_id] ?? null) : null, 'reviewed_on' => $a->reviewed_on?->toDateString()];
    }

    /** @return array<string, mixed> */
    private function presentRequest(PopiaRequest $r): array
    {
        $left = (int) Checks::today()->diffInDays($r->due_on, false);

        return ['id' => $r->id, 'kind' => $r->kind, 'kind_label' => self::REQUEST_KINDS[$r->kind] ?? $r->kind, 'requester' => $r->requester, 'contact' => $r->contact, 'details' => $r->details,
            'received_on' => $r->received_on->toDateString(), 'due_on' => $r->due_on->toDateString(), 'days_left' => $r->status === 'open' ? $left : null,
            'extended' => $r->extended_reason !== null, 'extended_reason' => $r->extended_reason, 'can_extend' => $r->status === 'open' && $r->extended_reason === null && $left >= 0,
            'status' => $r->status, 'outcome' => $r->outcome, 'job_id' => $r->job_id, 'closed_at' => $r->closed_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function presentBreach(Breach $b): array
    {
        return ['id' => $b->id, 'found_at' => $b->found_at->toIso8601String(), 'what_happened' => $b->what_happened, 'kinds' => $b->kinds,
            'kind_labels' => array_values(array_map(fn (string $k): string => self::KINDS[$k] ?? $k, $b->kinds)), 'people_affected' => $b->people_affected, 'contained' => $b->contained,
            'regulator_at' => $b->regulator_at?->toIso8601String(), 'regulator_ref' => $b->regulator_ref, 'people_told_at' => $b->people_told_at?->toIso8601String(),
            'people_told_how' => $b->people_told_how, 'job_id' => $b->job_id, 'done' => $b->regulator_at !== null && $b->people_told_at !== null, 'portal' => self::REGULATOR_PORTAL];
    }

    private function profile(string $companyId): Profile
    {
        return Profile::query()->where('company_id', $companyId)->first() ?? new Profile(['company_id' => $companyId]);
    }

    private function activity(string $id): Activity
    {
        $a = Activity::query()->find($id);
        if (! $a instanceof Activity || ! $this->can($a->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That isn’t in the register, or you can’t see it.');
        }

        return $a;
    }

    private function request(string $id): PopiaRequest
    {
        $r = PopiaRequest::query()->find($id);
        if (! $r instanceof PopiaRequest || ! $this->can($r->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That request isn’t there, or you can’t see it.');
        }

        return $r;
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

    private function can(string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere(Permissions::POPIA), true);
    }

    private function assertManage(string $companyId): void
    {
        if (! $this->can($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the Information Officer and owners can see POPIA records.');
        }
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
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
