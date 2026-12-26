<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqCheckin;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqPilot;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * HQ's view of the pilot (Sprint 49B, ADR-0142): each customer's stage and days live,
 * the weekly check-ins with their health and actions, and pilot feedback that should
 * get an answer within one working day.
 */
final readonly class Pilot
{
    /** Pilot feedback waiting longer than this needs an answer. */
    public const ANSWER_WITHIN_HOURS = 24;

    public function __construct(private Customers $customers, private HqAudit $audit) {}

    /** @return array{summary: array<string, int|null>, customers: list<array<string, mixed>>, feedback: list<array<string, mixed>>} */
    public function board(): array
    {
        $pilots = HqPilot::query()->orderBy('started_on')->get();
        $ids = $pilots->pluck('group_id')->all();
        $checkins = HqCheckin::query()->whereIn('group_id', $ids)->orderByDesc('held_on')->orderByDesc('created_at')->get()->groupBy('group_id');
        $feedback = HqFeedback::query()->whereIn('group_id', $ids)->whereNull('merged_into')->whereNotIn('status', ['done', 'declined'])->orderBy('created_at')->get();
        $today = Carbon::now('Africa/Johannesburg')->startOfDay();
        $rows = [];
        foreach ($pilots as $p) {
            $c = $this->customers->find($p->group_id);
            $list = $checkins->get($p->group_id) ?? collect();
            $last = $list->first();
            $next = ($last !== null ? Carbon::parse($last->held_on->toDateString(), 'Africa/Johannesburg') : Carbon::parse($p->started_on->toDateString(), 'Africa/Johannesburg'))->addDays(7);
            $live = $c?->wentLiveAt?->copy()->setTimezone('Africa/Johannesburg');
            $open = $list->flatMap(fn (HqCheckin $ch): array => array_filter($ch->actions, fn (array $a): bool => ! $a['done']));
            $mine = $feedback->where('group_id', $p->group_id);
            $rows[] = [
                'id' => $p->group_id, 'name' => $c?->name, 'stage' => $c?->stage, 'cell' => $c?->cell, 'contact' => $p->contact,
                'started_on' => $p->started_on->toDateString(),
                'went_live_on' => $live?->toDateString(), 'days_live' => $live !== null ? (int) $live->copy()->startOfDay()->diffInDays($today) : null,
                'health' => array_values($list->take(6)->reverse()->map(fn (HqCheckin $ch): array => ['on' => $ch->held_on->toDateString(), 'health' => $ch->health])->all()),
                'last_check_in' => $last?->held_on->toDateString(), 'next_check_in' => $next->toDateString(), 'check_in_due' => $next->lte($today),
                'open_actions' => $open->count(), 'feedback_open' => $mine->count(),
                'feedback_waiting' => $mine->filter(fn (HqFeedback $f): bool => $this->waiting($f))->count(),
            ];
        }
        $live = array_filter($rows, fn (array $r): bool => $r['stage'] === 'live');
        $days = array_values(array_filter(array_column($rows, 'days_live'), 'is_int'));

        return [
            'summary' => ['customers' => count($rows), 'live' => count($live), 'days_live_avg' => $days !== [] ? (int) round(array_sum($days) / count($days)) : null,
                'check_ins_due' => count(array_filter($rows, fn (array $r): bool => $r['check_in_due'])),
                'feedback_waiting' => array_sum(array_column($rows, 'feedback_waiting')),
                'red' => count(array_filter($rows, fn (array $r): bool => (end($r['health'])['health'] ?? null) === 'red'))],
            'customers' => $rows,
            'feedback' => array_values($feedback->map(fn (HqFeedback $f): array => ['id' => $f->id, 'kind' => $f->kind, 'title' => $f->title, 'status' => $f->status,
                'workspace' => collect($rows)->firstWhere('id', $f->group_id)['name'] ?? null, 'created_at' => $f->created_at?->toIso8601String(),
                'waiting' => $this->waiting($f)])->sortByDesc('waiting')->values()->all()),
        ];
    }

    public function add(string $groupId, ?string $contact, HqStaff $staff): void
    {
        if ($this->customers->find($groupId) === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'No customer with this id.');
        }
        HqPilot::query()->firstOrCreate(['group_id' => $groupId], ['started_on' => now('Africa/Johannesburg')->toDateString(), 'contact' => $contact, 'added_by' => $staff->name]);
        $this->audit->record('hq.pilot.added', 'customer', $groupId, ['after' => ['contact' => $contact]], $staff);
    }

    public function remove(string $groupId, HqStaff $staff): void
    {
        HqPilot::query()->whereKey($groupId)->delete();
        $this->audit->record('hq.pilot.removed', 'customer', $groupId, [], $staff);
    }

    /** @return list<array<string, mixed>> */
    public function checkins(string $groupId): array
    {
        return array_values(HqCheckin::query()->where('group_id', $groupId)->orderByDesc('held_on')->orderByDesc('created_at')->limit(52)->get()
            ->map(fn (HqCheckin $c): array => ['id' => $c->id, 'held_on' => $c->held_on->toDateString(), 'health' => $c->health, 'notes' => $c->notes,
                'actions' => $c->actions, 'recorded_by' => $c->recorded_by])->all());
    }

    /**
     * @param  list<array{text: string, who?: string|null, due?: string|null}>  $actions
     */
    public function record(string $groupId, string $heldOn, string $health, ?string $notes, array $actions, HqStaff $staff): string
    {
        if (! HqPilot::query()->whereKey($groupId)->exists()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the customer to the pilot first.', ['errors' => ['group' => ['Add the customer to the pilot first.']]]);
        }
        $c = HqCheckin::create(['group_id' => $groupId, 'held_on' => $heldOn, 'health' => $health, 'notes' => $notes, 'recorded_by' => $staff->name,
            'actions' => array_values(array_map(fn (array $a): array => ['text' => $a['text'], 'who' => $a['who'] ?? null, 'due' => $a['due'] ?? null, 'done' => false], $actions))]);
        $this->audit->record('hq.pilot.checked_in', 'customer', $groupId, ['after' => ['health' => $health, 'actions' => count($actions)]], $staff);

        return $c->id;
    }

    public function tick(string $checkinId, int $index, bool $done, HqStaff $staff): void
    {
        $c = HqCheckin::query()->find($checkinId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No such check-in.');
        $actions = $c->actions;
        if (! isset($actions[$index])) {
            throw new ProblemException(404, 'not-found', 'Not found', 'No such action.');
        }
        $actions[$index]['done'] = $done;
        $c->forceFill(['actions' => $actions])->save();
        $this->audit->record('hq.pilot.action_'.($done ? 'done' : 'reopened'), 'customer', $c->group_id, ['after' => ['action' => $actions[$index]['text']]], $staff);
    }

    private function waiting(HqFeedback $f): bool
    {
        return $f->status === 'new' && $f->created_at !== null && $f->created_at->lt(now()->subHours(self::ANSWER_WITHIN_HOURS));
    }
}
