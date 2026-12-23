<?php

declare(strict_types=1);

namespace App\Modules\Desk\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Desk\Contracts\Tickets;
use App\Modules\Desk\Models\DeskSettings;
use App\Modules\Desk\Models\Message;
use App\Modules\Desk\Models\Ticket;
use App\Modules\Desk\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Targets\Contracts\TimeTargets;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Events\JobStatusChanged;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\DB;

/**
 * The service desk (Sprint 25A, ADR-0058). Tickets are jobs of a "Support
 * ticket" type with reply and fix time targets; the board shows them by status
 * with live countdowns. A ticket can become a job; when that job is done, the
 * ticket is marked fixed.
 */
final readonly class ServiceDesk implements Tickets
{
    public const TYPE = 'support_ticket';

    /** @var list<array{key: string, name: string, category: string}> */
    public const STATUSES = [
        ['key' => 'new', 'name' => 'New', 'category' => 'open'],
        ['key' => 'open', 'name' => 'Working on it', 'category' => 'active'],
        ['key' => 'waiting', 'name' => 'Waiting on the client', 'category' => 'active'],
        ['key' => 'on_job', 'name' => 'Waiting on a job', 'category' => 'active'],
        ['key' => 'fixed', 'name' => 'Fixed', 'category' => 'done'],
    ];

    /** Paused statuses: the time target doesn't run while we wait for someone else. */
    public const PAUSE = ['waiting', 'on_job'];

    /** Working minutes to reply and to fix, by priority (changeable in Time targets). */
    public const DEFAULT_TARGETS = [
        'urgent' => [60, 240],
        'high' => [120, 480],
        'normal' => [240, 960],
        'low' => [480, 2400],
    ];

    public function __construct(
        private Jobs $jobs,
        private TimeTargets $targets,
        private ClientDirectory $clients,
        private People $people,
        private Access $access,
        private AuthFactory $auth,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private ClientNotices $notices,
    ) {}

    /** @return array<string, mixed> */
    public function setup(string $companyId): array
    {
        if (! $this->can(Permissions::SETTINGS, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t turn on the service desk for this company.');
        }
        DB::transaction(function () use ($companyId): void {
            if (DeskSettings::query()->where('company_id', $companyId)->exists()) {
                return;
            }
            $typeId = $this->jobs->ensureType($companyId, self::TYPE, 'Support ticket', self::STATUSES, 'new');
            $this->targets->ensureRules($companyId, self::TYPE, array_map(fn (string $p, array $t): array => ['priority' => $p, 'respond_minutes' => $t[0], 'resolve_minutes' => $t[1],
                'name' => 'Support ticket: '.$p], array_keys(self::DEFAULT_TARGETS), array_values(self::DEFAULT_TARGETS)), self::PAUSE);
            $s = DeskSettings::query()->create(['company_id' => $companyId, 'ticket_type_id' => $typeId, 'enabled_by' => $this->userId()]);
            $this->audit->record('desk.enabled', 'desk_settings', $s->id, $companyId);
        });

        return $this->board($companyId, 'all');
    }

    /**
     * The board: tickets by status with their reply and fix countdowns, most urgent first.
     *
     * @return array<string, mixed>
     */
    public function board(string $companyId, string $filter): array
    {
        $enabled = DeskSettings::query()->where('company_id', $companyId)->exists();
        $base = ['company_id' => $companyId, 'enabled' => $enabled, 'can_setup' => $this->can(Permissions::SETTINGS, $companyId),
            'can_create' => $this->can('work.job.create', $companyId), 'defaults' => self::DEFAULT_TARGETS];
        if (! $enabled) {
            return $base + ['columns' => [], 'counts' => ['late' => 0, 'at_risk' => 0, 'unassigned' => 0, 'open' => 0]];
        }
        $refs = $this->jobs->findMany($this->jobs->idsOfType($companyId, self::TYPE, true));
        $me = $this->userId();
        if ($filter === 'mine') {
            $refs = array_filter($refs, fn (JobRef $r): bool => $r->ownerId === $me);
        } elseif ($filter === 'unassigned') {
            $refs = array_filter($refs, fn (JobRef $r): bool => $r->ownerId === null && $r->isOpen());
        }
        $cards = $this->cards(array_values($refs));
        $columns = [];
        foreach (self::STATUSES as $s) {
            $in = array_values(array_filter($cards, fn (array $c): bool => $c['status'] === $s['key']));
            usort($in, fn (array $a, array $b): int => [$a['sort'], $a['created_at']] <=> [$b['sort'], $b['created_at']]);
            $columns[] = ['key' => $s['key'], 'name' => $s['name'], 'category' => $s['category'], 'paused' => in_array($s['key'], self::PAUSE, true),
                'tickets' => array_map(fn (array $c): array => array_diff_key($c, ['sort' => 1]), $in)];
        }
        $open = array_filter($cards, fn (array $c): bool => $c['open']);

        return $base + ['ratings' => $this->ratings($companyId), 'columns' => $columns, 'counts' => [
            'open' => count($open),
            'late' => count(array_filter($open, fn (array $c): bool => $c['stage'] === 'over')),
            'at_risk' => count(array_filter($open, fn (array $c): bool => $c['stage'] === 'warning')),
            'unassigned' => count(array_filter($open, fn (array $c): bool => $c['owner'] === null)),
        ]];
    }

    /**
     * Logs a ticket (a phone call, a walk-in, an email someone forwards).
     *
     * @param  array{title: string, description?: string|null, priority?: string|null, channel?: string|null, requester_name?: string|null,
     *     requester_email?: string|null, requester_phone?: string|null, client_id?: string|null, owner_id?: string|null}  $d
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $d): array
    {
        if (! $this->can('work.job.create', $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t log tickets in this company.');
        }
        $this->assertEnabled($companyId);
        $channel = in_array($d['channel'] ?? 'phone', Ticket::CHANNELS, true) ? (string) ($d['channel'] ?? 'phone') : 'phone';
        $clientId = $d['client_id'] ?? null;
        $name = $this->clean($d['requester_name'] ?? null, 120);
        $email = $this->clean($d['requester_email'] ?? null, 200);
        $phone = $this->clean($d['requester_phone'] ?? null, 30);
        if ($clientId === null && ($email !== null || $phone !== null)) {
            $clientId = $this->clients->findByContact($email, $phone)?->id;
        }
        $ticket = $this->open($companyId, $d['title'], $d['description'] ?? null, (string) ($d['priority'] ?? 'normal'), $channel, $name, $email, $phone,
            $clientId, $d['owner_id'] ?? null, null, false);

        return $this->detail($ticket->job_id);
    }

    public function enabled(string $companyId): bool
    {
        return DeskSettings::query()->where('company_id', $companyId)->exists();
    }

    public function fromConversation(string $companyId, string $title, ?string $description, string $channel, ?string $name, ?string $email, ?string $phone,
        ?string $clientId, ?string $ownerId, string $sourceModule, string $sourceId, string $sourceLabel): JobRef
    {
        if (! $this->can('work.job.create', $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t log tickets in this company.');
        }
        $this->assertEnabled($companyId);
        $t = $this->open($companyId, $title, $description, 'normal', in_array($channel, Ticket::CHANNELS, true) ? $channel : 'email',
            $this->clean($name, 120), $this->clean($email, 200), $this->clean($phone, 30), $clientId, $ownerId, $sourceModule, false);

        return $this->jobs->find($t->job_id) ?? throw new \LogicException('Ticket job missing.');
    }

    /**
     * Opens a ticket (call inside the workspace's context). `conversationSource` = the module whose conversation replies go back through.
     */
    public function open(string $companyId, string $title, ?string $description, string $priority, string $channel, ?string $name, ?string $email, ?string $phone,
        ?string $clientId, ?string $ownerId, ?string $conversationSource, bool $system): Ticket
    {
        if ($clientId === null && ($email !== null || $phone !== null)) {
            $clientId = $this->clients->findByContact($email, $phone)?->id;
        }

        return DB::transaction(function () use ($companyId, $title, $description, $priority, $channel, $name, $email, $phone, $clientId, $ownerId, $conversationSource, $system): Ticket {
            $t = Ticket::query()->create(['company_id' => $companyId, 'job_id' => '00000000-0000-0000-0000-000000000000', 'channel' => $channel,
                'requester_name' => $name, 'requester_email' => $email !== null ? mb_strtolower($email) : null, 'requester_phone' => $phone,
                'created_by' => $this->userIdOrNull(), 'conversation_source' => $conversationSource]);
            $ref = $this->jobs->createJob($companyId, self::TYPE, $title, $description, $priority, $clientId, $ownerId, 'desk', $t->id,
                'Ticket'.($name !== null ? " from {$name}" : ''), $system);
            $t->forceFill(['job_id' => $ref->id])->save();

            return $t;
        });
    }

    /**
     * A reply to the client: by the conversation the ticket came from (email or WhatsApp), else by email with their private link.
     * The first reply moves a new ticket to "Working on it" (its reply clock stops).
     *
     * @return array<string, mixed>
     */
    public function reply(string $jobId, string $body): array
    {
        $ref = $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
        $t = Ticket::query()->where('job_id', $ref->id)->first() ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
        if (! $this->can('work.job.update', $ref->companyId) && $ref->ownerId !== $this->userIdOrNull()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t answer this ticket.');
        }
        $text = mb_substr(trim($body), 0, 8000);
        $me = $this->userId();
        $name = $this->people->names([$me])[$me] ?? 'Support';
        $via = $this->notices->reply($t, $ref, $name, $text);
        Message::query()->create(['company_id' => $t->company_id, 'ticket_id' => $t->id, 'from' => 'staff', 'author_name' => $name, 'user_id' => $me,
            'body' => $text, 'sent_via' => $via, 'created_at' => now()]);
        if ($ref->statusKey === 'new') {
            $this->jobs->setStatus($ref->id, 'open');
        }
        $this->audit->record('desk.ticket.replied', 'job', $ref->id, $ref->companyId, ['after' => ['via' => $via]]);

        return $this->detail($ref->id);
    }

    /**
     * Ratings over the last 30 days: how many, and the share that were good.
     *
     * @return array{count: int, good: int, okay: int, bad: int, happy_percent: int|null}
     */
    public function ratings(string $companyId): array
    {
        $rows = Ticket::query()->where('company_id', $companyId)->whereNotNull('rating')->where('rated_at', '>=', now()->subDays(30))->pluck('rating');
        $c = $rows->countBy();
        $n = $rows->count();

        return ['count' => $n, 'good' => (int) ($c['good'] ?? 0), 'okay' => (int) ($c['okay'] ?? 0), 'bad' => (int) ($c['bad'] ?? 0),
            'happy_percent' => $n > 0 ? (int) round(((int) ($c['good'] ?? 0)) * 100 / $n) : null];
    }

    /** @return array<string, mixed> the ticket part of a job, or `ticket: null` when the job isn't a ticket */
    public function detail(string $jobId): array
    {
        $ref = $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
        $t = Ticket::query()->where('job_id', $ref->id)->first();
        if (! $t instanceof Ticket) {
            return ['job_id' => $ref->id, 'ticket' => null];
        }
        $work = $t->work_job_id !== null ? $this->jobs->find($t->work_job_id) : null;

        return ['job_id' => $ref->id, 'ticket' => [
            'channel' => $t->channel, 'requester' => ['name' => $t->requester_name, 'email' => $t->requester_email, 'phone' => $t->requester_phone],
            'work_job' => $work !== null ? ['id' => $work->id, 'reference' => $work->reference, 'title' => $work->title, 'status_name' => $work->statusName, 'open' => $work->isOpen()] : null,
            'clocks' => $this->targets->clocksFor([$ref->id])[$ref->id] ?? [],
            'can_make_job' => $t->work_job_id === null && $ref->isOpen() && $this->can('work.job.create', $ref->companyId),
            'messages' => array_values(Message::query()->where('ticket_id', $t->id)->orderBy('created_at')->limit(300)->get()
                ->map(fn (Message $m): array => ['from' => $m->from, 'author' => $m->author_name, 'body' => $m->body, 'via' => $m->sent_via, 'at' => $m->created_at->toIso8601String()])->all()),
            'replies_via' => $t->conversation_source === 'inbox' ? ($t->channel === 'whatsapp' ? 'whatsapp' : 'email') : ($t->requester_email !== null ? 'email' : null),
            'rating' => $t->rating !== null ? ['value' => $t->rating, 'comment' => $t->rating_comment, 'at' => $t->rated_at?->toIso8601String()] : null,
        ]];
    }

    /**
     * The ticket becomes a job (an on-site visit, a repair): the job is linked, the ticket waits on it,
     * and when the job is done the ticket is marked fixed.
     *
     * @return array<string, mixed>
     */
    public function makeJob(string $ticketJobId, ?string $title, ?string $ownerId): array
    {
        $ref = $this->jobs->find($ticketJobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
        $t = Ticket::query()->where('job_id', $ref->id)->first() ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
        if ($t->work_job_id !== null) {
            throw new ProblemException(409, 'conflict', 'Already a job', 'This ticket already has a job.');
        }
        if (! $ref->isOpen()) {
            throw new ProblemException(409, 'conflict', 'Already fixed', 'This ticket is closed.');
        }
        DB::transaction(function () use ($ref, $t, $title, $ownerId): void {
            $job = $this->jobs->createJob($ref->companyId, null, $title !== null && trim($title) !== '' ? $title : $ref->title, "From ticket {$ref->reference}.", 'normal',
                $ref->clientId, $ownerId ?? $this->userIdOrNull(), 'desk', $t->id, "Ticket {$ref->reference}");
            $this->jobs->linkSameRequest($ref->id, $job->id);
            $t->forceFill(['work_job_id' => $job->id])->save();
            $this->jobs->setStatus($ref->id, 'on_job');
            $this->audit->record('desk.ticket.made_job', 'job', $ref->id, $ref->companyId, ['after' => ['job' => $job->reference]]);
        });

        return $this->detail($ref->id);
    }

    /** A ticket's job finished: mark the ticket fixed (its fix clock stops). */
    public function workJobChanged(JobStatusChanged $e): void
    {
        if (! in_array($e->category, ['done'], true)) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e): void {
            $t = Ticket::query()->where('work_job_id', $e->jobId)->first();
            if ($t instanceof Ticket) {
                $this->jobs->setStatus($t->job_id, 'fixed', true);
            }
            $self = Ticket::query()->where('job_id', $e->jobId)->first();
            if ($self instanceof Ticket && $self->rating_asked_at === null) {
                $self->forceFill(['rating_asked_at' => now()])->save();
                $ref = $this->jobs->findForPlatform([$self->job_id])[$self->job_id] ?? null;
                if ($ref !== null) {
                    $this->notices->askRating($self, $ref);
                }
            }
        });
    }

    // --- helpers ---

    /**
     * @param  list<JobRef>  $refs
     * @return list<array<string, mixed>>
     */
    private function cards(array $refs): array
    {
        if ($refs === []) {
            return [];
        }
        $ids = array_map(fn (JobRef $r): string => $r->id, $refs);
        $tickets = Ticket::query()->whereIn('job_id', $ids)->get()->keyBy('job_id');
        $clocks = $this->targets->clocksFor($ids);
        $owners = $this->people->names(array_values(array_unique(array_filter(array_map(fn (JobRef $r): ?string => $r->ownerId, $refs)))));
        $clients = $this->clients->names(array_values(array_unique(array_filter(array_map(fn (JobRef $r): ?string => $r->clientId, $refs)))));
        $out = [];
        foreach ($refs as $r) {
            /** @var Ticket|null $t */
            $t = $tickets->get($r->id);
            $mine = $clocks[$r->id] ?? [];
            $live = array_values(array_filter($mine, fn (array $c): bool => $c['stopped_at'] === null));
            $next = $live[0] ?? null;
            $stage = $live === [] ? 'none' : (in_array('over', array_column($live, 'stage'), true) ? 'over' : (in_array('warning', array_column($live, 'stage'), true) ? 'warning' : 'on_track'));
            $out[] = [
                'id' => $r->id, 'reference' => $r->reference, 'title' => $r->title, 'status' => $r->statusKey ?? '', 'open' => $r->isOpen(), 'priority' => $r->priority ?? 'normal',
                'owner' => $r->ownerId !== null ? ['id' => $r->ownerId, 'name' => $owners[$r->ownerId] ?? 'Someone'] : null,
                'client' => $r->clientId !== null ? ($clients[$r->clientId] ?? null) : null,
                'requester' => $t?->requester_name, 'channel' => $t->channel ?? 'staff', 'work_job_id' => $t?->work_job_id,
                'clocks' => $mine, 'stage' => $stage, 'created_at' => $t?->created_at?->toIso8601String() ?? '',
                'sort' => $next !== null && $next['due_at'] !== null && ! $next['paused'] ? $next['due_at'] : '9999',
            ];
        }

        return $out;
    }

    private function assertEnabled(string $companyId): void
    {
        if (! DeskSettings::query()->where('company_id', $companyId)->exists()) {
            throw new ProblemException(409, 'not_enabled', 'Service desk is off', 'Turn on the service desk for this company first.');
        }
    }

    private function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    private function clean(?string $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private function userId(): string
    {
        return $this->userIdOrNull() ?? throw new \LogicException('Not signed in.');
    }

    private function userIdOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }
}
