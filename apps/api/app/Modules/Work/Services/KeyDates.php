<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Models\KeyDate;
use App\Modules\Work\Models\KeyDateDue;
use App\Modules\Work\Notifications\KeyDateComing;
use App\Support\Dates\SarsDates;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * Key dates on jobs (Sprint 27A, ADR-0067): SARS deadlines, prescription
 * dates, court dates and filings, with reminders a chosen number of days
 * ahead to the job's owner and watchers, and one list of every date coming up.
 */
final readonly class KeyDates
{
    public const DEFAULT_REMIND = [14, 3, 1];

    public const TZ = 'Africa/Johannesburg';

    public function __construct(
        private JobReader $reader,
        private JobAccess $access,
        private JobHistory $history,
        private People $people,
        private JobLinks $links,
        private Organisations $organisations,
        private AuditTrail $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function forJob(string $jobId): array
    {
        $job = $this->reader->find($jobId);

        return array_values(KeyDate::query()->where('job_id', $job->id)->orderBy('due_on')->get()->map(fn (KeyDate $d): array => $this->present($d, $job))->all());
    }

    /**
     * @param  list<int>|null  $remind
     * @return array<string, mixed>
     */
    public function add(string $jobId, string $label, string $kind, string $dueOn, ?array $remind): array
    {
        $job = $this->reader->find($jobId);
        $this->access->assertUpdate($job);
        $d = KeyDate::query()->create(['company_id' => $job->company_id, 'job_id' => $job->id, 'label' => $this->label($label), 'kind' => $this->kind($kind),
            'due_on' => $this->date($dueOn), 'remind_days' => $this->remind($remind), 'reminded' => [], 'created_by' => $this->access->userId()]);
        $this->schedule($d);
        $this->history->add($job, 'key_date.added', ['label' => $d->label, 'due_on' => $d->due_on->toDateString()], 'internal');
        $this->audit->record('work.key_date.added', 'job', $job->id, $job->company_id, ['after' => ['label' => $d->label, 'due_on' => $d->due_on->toDateString()]]);

        return $this->present($d, $job);
    }

    /**
     * @param  array{label?: string, kind?: string, due_on?: string, remind_days?: list<int>|null, done?: bool}  $changes
     * @return array<string, mixed>
     */
    public function change(string $id, array $changes): array
    {
        [$d, $job] = $this->find($id);
        $this->access->assertUpdate($job);
        if (isset($changes['label'])) {
            $d->label = $this->label($changes['label']);
        }
        if (isset($changes['kind'])) {
            $d->kind = $this->kind($changes['kind']);
        }
        if (isset($changes['due_on'])) {
            $d->due_on = Carbon::parse($this->date($changes['due_on']));
            $d->reminded = [];
        }
        if (array_key_exists('remind_days', $changes)) {
            $d->remind_days = $this->remind($changes['remind_days']);
        }
        if (array_key_exists('done', $changes)) {
            $d->done_at = $changes['done'] ? Carbon::now() : null;
            $d->done_by = $changes['done'] ? $this->access->userId() : null;
            if ($changes['done']) {
                $this->history->add($job, 'key_date.done', ['label' => $d->label], 'internal');
            }
        }
        $d->save();
        $this->schedule($d);

        return $this->present($d, $job);
    }

    public function remove(string $id): void
    {
        [$d, $job] = $this->find($id);
        $this->access->assertUpdate($job);
        KeyDateDue::query()->where('key_date_id', $d->id)->delete();
        $d->delete();
        $this->audit->record('work.key_date.removed', 'job', $job->id, $job->company_id, ['before' => ['label' => $d->label, 'due_on' => $d->due_on->toDateString()]]);
    }

    /**
     * Every open key date in a period, across the jobs the person can see: the deadline list.
     *
     * @return array{dates: list<array<string, mixed>>, overdue: int}
     */
    public function upcoming(?string $companyId, string $from, string $to, bool $mine): array
    {
        $jobs = $this->access->visible(Job::query())->whereNull('archived_at');
        if ($companyId !== null) {
            $jobs->where('company_id', $companyId);
        }
        if ($mine) {
            $me = $this->access->userId();
            $jobs->where(fn ($q) => $q->where('owner_id', $me)->orWhereIn('id', JobWatcher::query()->where('user_id', $me)->select('job_id')));
        }
        $base = KeyDate::query()->whereIn('job_id', $jobs->select('id'))->whereNull('done_at');
        $rows = (clone $base)->whereBetween('due_on', [$this->date($from), $this->date($to)])->with('job')->orderBy('due_on')->limit(500)->get();
        $owners = $this->people->names(array_values(array_unique(array_filter($rows->map(fn (KeyDate $d): ?string => $d->job?->owner_id)->all()))));

        return ['dates' => array_values($rows->map(fn (KeyDate $d): array => $this->present($d, $d->job, $owners))->all()),
            'overdue' => (clone $base)->where('due_on', '<', $this->today()->toDateString())->count()];
    }

    /** @return list<array{date: string, label: string, rule: string}> */
    public function sars(string $from, string $to): array
    {
        $f = Carbon::parse($this->date($from));
        $t = Carbon::parse($this->date($to));
        if ($f->diffInMonths($t) > 24) {
            throw $this->invalid('to', 'Choose up to two years at a time.');
        }

        return SarsDates::between($f, $t);
    }

    /** @return array{date: string, years: int, rule: string} */
    public function prescription(string $kind, string $from): array
    {
        return SarsDates::prescription($kind, Carbon::parse($this->date($from)));
    }

    /**
     * Sends today's reminders for one workspace (run by the scheduler inside its context).
     *
     * @param  list<string>  $ids
     */
    public function remindDue(array $ids): int
    {
        $sent = 0;
        $today = $this->today();
        foreach (KeyDate::query()->whereIn('id', $ids)->whereNull('done_at')->with('job')->get() as $d) {
            $days = (int) $today->diffInDays($d->due_on, false);
            $job = $d->job;
            if ($job !== null && $job->archived_at === null && in_array($days, $d->remind_days, true) && ! in_array($days, $d->reminded, true)) {
                $to = array_values(array_unique(array_filter([$job->owner_id, ...JobWatcher::query()->where('job_id', $job->id)->pluck('user_id')->map(fn ($u): string => (string) $u)->all()])));
                if ($to === []) {
                    $to = [$d->created_by];
                }
                $this->people->notify($to, (new KeyDateComing($d->label, $job->reference, $job->title, $d->due_on->format('D j M Y'), $days, $this->links->job($job->company_id, $job->id)))
                    ->withBrand($this->organisations->mailBrand($job->company_id)));
                $d->reminded = [...$d->reminded, $days];
                $d->save();
                $sent++;
            }
            $this->schedule($d);
        }

        return $sent;
    }

    /** Puts (or clears) the next reminder day in the scheduler's table. */
    private function schedule(KeyDate $d): void
    {
        $today = $this->today();
        $next = null;
        if ($d->done_at === null) {
            foreach ($d->remind_days as $days) {
                $on = $d->due_on->copy()->subDays($days);
                if (! in_array($days, $d->reminded, true) && $on->gte($today) && ($next === null || $on->lt($next))) {
                    $next = $on;
                }
            }
        }
        if ($next === null) {
            KeyDateDue::query()->where('key_date_id', $d->id)->delete();

            return;
        }
        KeyDateDue::query()->updateOrCreate(['key_date_id' => $d->id], ['group_id' => $d->group_id, 'remind_on' => $next->toDateString()]);
    }

    /**
     * @param  array<string, string>|null  $owners
     * @return array<string, mixed>
     */
    private function present(KeyDate $d, ?Job $job, ?array $owners = null): array
    {
        $days = (int) $this->today()->diffInDays($d->due_on, false);

        return ['id' => $d->id, 'job_id' => $d->job_id, 'company_id' => $d->company_id, 'label' => $d->label, 'kind' => $d->kind, 'due_on' => $d->due_on->toDateString(),
            'days' => $days, 'remind_days' => $d->remind_days, 'done' => $d->done_at !== null,
            'job' => $job === null ? null : ['id' => $job->id, 'reference' => $job->reference, 'title' => $job->title,
                'owner' => $job->owner_id !== null && $owners !== null ? ['id' => $job->owner_id, 'name' => $owners[$job->owner_id] ?? null] : null]];
    }

    /** @return array{0: KeyDate, 1: Job} */
    private function find(string $id): array
    {
        $d = KeyDate::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This date doesn’t exist or you can’t see it.');

        return [$d, $this->reader->find($d->job_id)];
    }

    private function label(string $label): string
    {
        $label = trim($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > 160) {
            throw $this->invalid('label', 'Say what the date is (2 to 160 characters).');
        }

        return $label;
    }

    private function kind(string $kind): string
    {
        return in_array($kind, KeyDate::KINDS, true) ? $kind : throw $this->invalid('kind', 'Choose a kind of date.');
    }

    private function date(string $date): string
    {
        $d = Carbon::createFromFormat('Y-m-d', $date);
        if ($d === null || $d->format('Y-m-d') !== $date) {
            throw $this->invalid('due_on', 'Choose a date.');
        }

        return $date;
    }

    /**
     * @param  list<int>|null  $remind
     * @return list<int>
     */
    private function remind(?array $remind): array
    {
        $remind ??= self::DEFAULT_REMIND;
        $clean = array_values(array_unique(array_filter(array_map('intval', $remind), fn (int $n): bool => $n >= 0 && $n <= 120)));
        rsort($clean);
        if (count($clean) > 6) {
            throw $this->invalid('remind_days', 'Up to six reminders.');
        }

        return $clean;
    }

    private function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TZ)->toDateString());
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
