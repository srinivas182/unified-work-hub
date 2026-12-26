<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqIncident;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Models\Subscription;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * HQ → Launch (Sprint 52, ADR-0145): open the doors in one step once the launch checks pass:
 * self sign-up open, free trials on and sign-ups only to safeguarded cells. Then watch the
 * launch closely, with a support rota for who's on duty each day.
 */
final readonly class Launch
{
    private const TZ = 'Africa/Johannesburg';

    public function __construct(private LaunchReadiness $readiness, private PlatformSettings $settings, private SignUpSettings $signUps,
        private Cells $cells, private CellFleet $fleet, private Customers $customers, private HqAudit $audit) {}

    /** @return array<string, mixed> */
    public function state(): array
    {
        $readiness = $this->readiness->board();
        $trial = $this->signUps->show();
        $paystack = $this->settings->value('paystack.secret_key');
        $preflight = [
            ['key' => 'readiness', 'label' => 'All launch checks passed', 'detail' => "{$readiness['done']} of {$readiness['total']} (HQ → Launch readiness)", 'done' => $readiness['ready']],
            ['key' => 'packages', 'label' => 'Packages on sale', 'detail' => count($trial['packages']).' on the website', 'done' => $trial['packages'] !== []],
            ['key' => 'trial', 'label' => 'Free trial set up', 'detail' => $trial['trial_package'] !== null ? 'Trying '.$trial['trial_package'].', then '.($trial['after_trial_package'] ?? '—') : 'HQ → Sign-ups', 'done' => $trial['trial_package'] !== null && $trial['after_trial_package'] !== null],
            ['key' => 'payments', 'label' => 'Card payments live (Paystack)', 'detail' => $paystack === '' ? 'HQ → Platform keys → Paystack' : (str_starts_with($paystack, 'sk_live_') ? 'Live keys' : 'Test keys: switch to live keys'), 'done' => str_starts_with($paystack, 'sk_live_')],
            ['key' => 'sales', 'label' => 'WhatsApp sales number on the website', 'detail' => $this->settings->value('our_whatsapp.sales') !== '' ? $this->settings->value('our_whatsapp.sales') : 'HQ → Platform keys → Our WhatsApp', 'done' => $this->settings->value('our_whatsapp.sales') !== ''],
            ['key' => 'rota', 'label' => 'Support rota for the first two weeks', 'detail' => $this->rotaDays().' of 14 days covered', 'done' => $this->rotaDays() >= 14],
        ];
        $launchedAt = PlatformSetting::query()->where('key', 'launch.launched_at')->value('value');

        return [
            'launched_at' => is_string($launchedAt) ? $launchedAt : null,
            'launched_by' => PlatformSetting::query()->where('key', 'launch.launched_by')->value('value'),
            'sign_ups' => $this->settings->value('launch.signups') !== '' ? $this->settings->value('launch.signups') : (string) config('uwh.sign_up.mode', 'open'),
            'safeguards_required' => $this->fleet->safeguardsRequired(),
            'preflight' => $preflight,
            'ready' => count(array_filter($preflight, fn (array $p): bool => $p['done'])) === count($preflight),
            'monitoring' => $this->monitoring(),
            'on_duty' => $this->onDuty(),
        ];
    }

    /**
     * Opens the doors: sign-ups open, trials on, sign-ups only to safeguarded cells.
     * Without every pre-flight check, only an owner can go ahead, with a reason.
     *
     * @return array{reached: int, failed: list<string>}
     */
    public function open(HqStaff $staff, ?string $override): array
    {
        $state = $this->state();
        if (! $state['ready'] && ($staff->role !== HqStaff::ROLE_OWNER || $override === null || mb_strlen(trim($override)) < 20)) {
            $open = array_column(array_filter($state['preflight'], fn (array $p): bool => ! $p['done']), 'label');
            throw new ProblemException(409, 'not-ready', 'Not ready to open', 'Still open: '.implode('; ', $open).'. An owner can open anyway with a reason.', ['open' => $open]);
        }
        $trial = $this->signUps->show();
        if ($trial['trial_package'] === null || $trial['after_trial_package'] === null) {
            throw new ProblemException(409, 'no-trial', 'Set up the free trial first', 'Choose the package new sign-ups try, and where they go after, under HQ → Sign-ups.');
        }
        $this->signUps->save($staff, true, $trial['trial_package'], $trial['after_trial_package']);
        $this->fleet->requireSafeguards(true);
        foreach (['launch.signups' => 'open', 'launch.launched_at' => now()->toIso8601String(), 'launch.launched_by' => $staff->name] as $key => $value) {
            PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staff->id]);
        }
        $this->audit->record('hq.launch.opened', 'launch', null, ['after' => ['override' => $override, 'preflight' => array_column($state['preflight'], 'done', 'key')]], $staff);

        return $this->cells->putToAll('platform/settings', ['settings' => $this->settings->feed()]);
    }

    /**
     * Sign-ups "open" or "waitlist": the brake if something goes wrong on launch day.
     *
     * @return array{reached: int, failed: list<string>}
     */
    public function signUps(string $mode, HqStaff $staff): array
    {
        PlatformSetting::query()->updateOrCreate(['key' => 'launch.signups'], ['value' => $mode, 'updated_by' => $staff->id]);
        $this->audit->record('hq.launch.sign_ups_'.$mode, 'launch', null, [], $staff);

        return $this->cells->putToAll('platform/settings', ['settings' => $this->settings->feed()]);
    }

    /** @return list<array{date: string, weekday: string, primary: array{id: string, name: string}|null, backup: array{id: string, name: string}|null, note: string|null}> */
    public function rota(int $days = 14): array
    {
        $from = Carbon::now(self::TZ)->startOfDay();
        $rows = DB::table('hq_rota')->whereBetween('on_date', [$from->toDateString(), $from->copy()->addDays($days - 1)->toDateString()])->get()->keyBy('on_date');
        $names = HqStaff::query()->pluck('name', 'id');
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i);
            $row = $rows->get($d->toDateString());
            $who = fn (?string $id): ?array => $id !== null && isset($names[$id]) ? ['id' => $id, 'name' => (string) $names[$id]] : null;
            $out[] = ['date' => $d->toDateString(), 'weekday' => $d->format('D'), 'primary' => $who($row->primary_id ?? null), 'backup' => $who($row->backup_id ?? null), 'note' => $row->note ?? null];
        }

        return $out;
    }

    public function setRota(string $date, string $primaryId, ?string $backupId, ?string $note, HqStaff $staff): void
    {
        if ($backupId !== null && $backupId === $primaryId) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a different person as backup.', ['errors' => ['backup_id' => ['Choose a different person as backup.']]]);
        }
        foreach (array_filter([$primaryId, $backupId]) as $id) {
            if (! HqStaff::query()->whereKey($id)->exists()) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone from HQ staff.', ['errors' => ['primary_id' => ['Choose someone from HQ staff.']]]);
            }
        }
        DB::table('hq_rota')->updateOrInsert(['on_date' => $date], ['primary_id' => $primaryId, 'backup_id' => $backupId, 'note' => $note, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit->record('hq.launch.rota_set', 'rota', $date, ['after' => ['primary' => $primaryId, 'backup' => $backupId]], $staff);
    }

    /**
     * HQ staff who can be put on the rota.
     *
     * @return list<array{id: string, name: string}>
     */
    public function staff(): array
    {
        return array_values(HqStaff::query()->whereIn('role', [HqStaff::ROLE_OWNER, HqStaff::ROLE_ADMIN, HqStaff::ROLE_SUPPORT])->orderBy('name')->get(['id', 'name'])
            ->map(fn (HqStaff $s): array => ['id' => $s->id, 'name' => $s->name])->all());
    }

    /** @return array{primary: string, backup: string|null}|null */
    public function onDuty(): ?array
    {
        $row = DB::table('hq_rota')->where('on_date', Carbon::now(self::TZ)->toDateString())->first();
        if ($row === null) {
            return null;
        }
        $names = HqStaff::query()->whereIn('id', array_filter([$row->primary_id, $row->backup_id]))->pluck('name', 'id');

        return ['primary' => (string) ($names[$row->primary_id] ?? ''), 'backup' => $row->backup_id !== null ? (string) ($names[$row->backup_id] ?? '') : null];
    }

    /** @return array<string, int|null> */
    private function monitoring(): array
    {
        $today = Carbon::now(self::TZ)->startOfDay();
        $overview = $this->customers->overview(2);
        $notReporting = array_sum(array_column($overview['cells'], 'not_reporting'));

        return [
            'sign_ups_today' => $this->customers->newSince($today->copy()->utc()),
            'sign_ups_7d' => $this->customers->newSince($today->copy()->subDays(6)->utc()),
            'trials_running' => Subscription::query()->where('status', 'trial')->count(),
            'payments_failing' => Subscription::query()->where('status', 'past_due')->count(),
            'incidents_open' => HqIncident::query()->where('status', '!=', 'resolved')->count(),
            'feedback_waiting' => HqFeedback::query()->where('status', 'new')->whereNull('merged_into')->where('created_at', '<', now()->subDay())->count(),
            'cells_not_reporting' => $notReporting,
            'packages_on_sale' => Package::query()->where('status', Package::STATUS_PUBLISHED)->count(),
        ];
    }

    private function rotaDays(): int
    {
        $from = Carbon::now(self::TZ)->toDateString();

        return DB::table('hq_rota')->whereBetween('on_date', [$from, Carbon::now(self::TZ)->addDays(13)->toDateString()])->count();
    }
}
