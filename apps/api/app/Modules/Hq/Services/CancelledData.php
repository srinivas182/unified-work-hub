<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\BillingAccount;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Notifications\DataDeletionNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Deleting a cancelled workspace's data (Sprint 53I, ADR-0149). POPIA asks us
 * not to keep personal information longer than needed, so 90 days after a
 * package is cancelled the workspace is deleted, after two emails to the
 * billing contact. HQ has one switch, on unless someone turns it off; off,
 * nothing is emailed or deleted.
 *
 * The date: 90 days after cancelling, but never sooner than 30 days after the
 * first email, so turning the switch back on never deletes without notice.
 * The last email goes 7 days before. Invoices and the billing name stay,
 * because tax law asks us to keep them; card and debit-order tokens go.
 */
final readonly class CancelledData
{
    public const DAYS = 90;

    public const NOTICE_DAYS = 30;

    public const FINAL_DAYS = 7;

    private const SETTING = 'retention.delete_cancelled';

    private const TZ = 'Africa/Johannesburg';

    public function __construct(private Customers $customers, private HqAudit $audit) {}

    public function enabled(): bool
    {
        return PlatformSetting::query()->where('key', self::SETTING)->value('value') !== 'off';
    }

    public function setEnabled(bool $on, HqStaff $staff): void
    {
        if ($on === $this->enabled()) {
            return;
        }
        PlatformSetting::query()->updateOrCreate(['key' => self::SETTING], ['value' => $on ? 'on' : 'off', 'updated_by' => $staff->id]);
        $this->audit->record($on ? 'hq.retention.delete_cancelled_on' : 'hq.retention.delete_cancelled_off', 'retention', null, ['after' => ['on' => $on]], $staff);
    }

    /**
     * The switch and every cancelled workspace with its dates.
     *
     * @return array{on: bool, days: int, changed_at: string|null, workspaces: list<array{group_id: string, name: string|null, cancelled_on: string|null, deletes_on: string|null, warned_on: string|null, final_on: string|null, deleted_at: string|null, state: string}>}
     */
    public function state(?Carbon $today = null): array
    {
        $today ??= self::today();
        $on = $this->enabled();
        $rows = Subscription::query()->where(fn ($q) => $q->where('status', 'cancelled')->orWhereNotNull('data_deleted_at'))
            ->orderByRaw('data_deleted_at is not null')->orderBy('cancelled_on')->limit(500)->get();
        $list = [];
        foreach ($rows as $sub) {
            $deletes = $sub->data_deleted_at === null ? $this->deletesOn($sub) : null;
            $list[] = [
                'group_id' => $sub->group_id,
                'name' => $this->customers->find($sub->group_id)?->name,
                'cancelled_on' => $sub->cancelled_on?->toDateString(),
                'deletes_on' => $deletes?->toDateString(),
                'warned_on' => $sub->deletion_warned_on?->toDateString(),
                'final_on' => $sub->deletion_final_on?->toDateString(),
                'deleted_at' => $sub->data_deleted_at?->toIso8601String(),
                'state' => match (true) {
                    $sub->data_deleted_at !== null => 'deleted',
                    ! $on => 'kept',
                    $deletes !== null && $deletes->lte($today) => 'due',
                    $sub->deletion_warned_on !== null => 'warned',
                    default => 'waiting',
                },
            ];
        }
        $changed = PlatformSetting::query()->where('key', self::SETTING)->value('updated_at');

        return ['on' => $on, 'days' => self::DAYS, 'changed_at' => $changed !== null ? Carbon::parse((string) $changed)->toIso8601String() : null, 'workspaces' => $list];
    }

    /**
     * The daily run: emails, then deletions that are due. Off: nothing at all.
     *
     * @return array{on: bool, warned: int, final: int, deleted: int, failed: list<string>}
     */
    public function run(?Carbon $today = null): array
    {
        $today ??= self::today();
        $out = ['on' => $this->enabled(), 'warned' => 0, 'final' => 0, 'deleted' => 0, 'failed' => []];
        if (! $out['on']) {
            return $out;
        }
        $subs = Subscription::query()->where('status', 'cancelled')->whereNull('data_deleted_at')->whereNotNull('cancelled_on')
            ->whereDate('cancelled_on', '<=', $today->copy()->subDays(self::DAYS - self::NOTICE_DAYS)->toDateString())->get();
        foreach ($subs as $sub) {
            try {
                if ($sub->deletion_warned_on === null) {
                    $sub->forceFill(['deletion_warned_on' => $today])->save();
                    $this->email($sub, 'first');
                    $out['warned']++;

                    continue; // a fresh first email always gives the full 30 days
                }
                $deletes = $this->deletesOn($sub) ?? throw new \LogicException('No date.');
                if ($sub->deletion_final_on === null) {
                    if ($today->gte($deletes->copy()->subDays(self::FINAL_DAYS))) {
                        $sub->forceFill(['deletion_final_on' => $today])->save();
                        $this->email($sub, 'final');
                        $out['final']++;
                    }

                    continue;
                }
                if ($today->gte($deletes) && $today->gte($sub->deletion_final_on->copy()->addDays(self::FINAL_DAYS))) {
                    $this->erase($sub);
                    $out['deleted']++;
                }
            } catch (\Throwable $e) {
                report($e);
                $out['failed'][] = $sub->group_id; // tried again tomorrow
            }
        }

        return $out;
    }

    /** South Africa's date, as a plain date like the stored ones (midnight in the app's time zone). */
    private static function today(): Carbon
    {
        return Carbon::parse(now(self::TZ)->toDateString());
    }

    /** 90 days after cancelling, and at least 30 days after the first email. */
    public function deletesOn(Subscription $sub): ?Carbon
    {
        if ($sub->cancelled_on === null) {
            return null;
        }
        $date = $sub->cancelled_on->copy()->addDays(self::DAYS);
        if ($sub->deletion_warned_on !== null && $sub->deletion_warned_on->copy()->addDays(self::NOTICE_DAYS)->gt($date)) {
            $date = $sub->deletion_warned_on->copy()->addDays(self::NOTICE_DAYS);
        }

        return $date;
    }

    private function erase(Subscription $sub): void
    {
        $result = $this->customers->erase($sub->group_id);
        DB::transaction(function () use ($sub): void {
            BillingAccount::query()->whereKey($sub->group_id)->update(['card_token' => null, 'card_label' => null, 'mandate_token' => null,
                'mandate_label' => null, 'mandate_status' => null, 'method' => 'none']);
            DB::table('hq_feedback')->where('group_id', $sub->group_id)->delete();
            DB::table('hq_checkins')->where('group_id', $sub->group_id)->delete();
            $sub->forceFill(['data_deleted_at' => now()])->save();
        });
        $this->audit->record('hq.retention.workspace_deleted', 'customer', $sub->group_id, ['after' => ['cancelled_on' => $sub->cancelled_on?->toDateString(), 'files' => $result['files']]]);
    }

    /** @param 'first'|'final' $which */
    private function email(Subscription $sub, string $which): void
    {
        $account = BillingAccount::query()->find($sub->group_id);
        $customer = $this->customers->find($sub->group_id);
        $deletes = $this->deletesOn($sub);
        if ($account === null || $customer === null || $deletes === null) {
            return;
        }
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.($customer->primaryHost ?? 'app.'.config('uwh.platform_domain')).(is_numeric($port) ? ':'.$port : '').'/settings/plan';
        Notification::route('mail', $account->email)->notify(new DataDeletionNotice($which, (string) ($customer->name ?? $customer->slug), $deletes->toDateString(), $url));
        $this->audit->record('hq.retention.'.($which === 'first' ? 'warned' : 'final_warning'), 'customer', $sub->group_id, ['after' => ['deletes_on' => $deletes->toDateString()]]);
    }
}
