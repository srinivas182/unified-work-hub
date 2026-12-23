<?php

declare(strict_types=1);

namespace App\Modules\Desk\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Desk\Models\ClientLink;
use App\Modules\Desk\Models\DeskSettings;
use App\Modules\Desk\Models\Message;
use App\Modules\Desk\Models\Ticket;
use App\Modules\Desk\Notifications\TicketNews;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Inbox\Events\ReplySent;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * The client side of the service desk (Sprint 25B, ADR-0059): a public "get
 * help" form per company, a private link (no password) to follow and answer
 * their tickets, and rating a fixed ticket from email, WhatsApp or the page.
 * Answers never say whether someone is already a client.
 */
final readonly class ClientPortal
{
    public const MAX_PHOTOS = 5;

    public function __construct(
        private ServiceDesk $desk,
        private ClientNotices $notices,
        private Jobs $jobs,
        private People $people,
        private WhatsAppActions $whatsapp,
        private CompanyMail $mail,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private Articles $articles,
    ) {}

    /** @return array<string, mixed> what the help page shows: the company's name and whether it takes requests */
    public function page(string $companyId): array
    {
        return $this->inWorkspace(function () use ($companyId): array {
            $names = $this->organisations->companyNames();
            if (! isset($names[$companyId]) || ! DeskSettings::query()->where('company_id', $companyId)->exists()) {
                throw new ProblemException(404, 'not_found', 'Not found', 'This help page isn’t available.');
            }

            return ['company' => ['id' => $companyId, 'name' => $names[$companyId]], 'articles' => $this->articles->published($companyId, null)];
        });
    }

    /** @return list<array<string, mixed>> published articles matching what the client types */
    public function searchArticles(string $companyId, string $q): array
    {
        return $this->inWorkspace(function () use ($companyId, $q): array {
            $this->page($companyId);

            return $this->articles->published($companyId, $q);
        });
    }

    /** @return array<string, mixed> */
    public function article(string $companyId, string $id): array
    {
        return $this->inWorkspace(function () use ($companyId, $id): array {
            $page = $this->page($companyId);

            return ['company' => $page['company'], 'article' => $this->articles->publicArticle($companyId, $id)
                ?? throw new ProblemException(404, 'not_found', 'Not found', 'That article isn’t available.')];
        });
    }

    public function vote(string $companyId, string $id, bool $helpful): void
    {
        $this->inWorkspace(fn () => $this->articles->vote($companyId, $id, $helpful));
    }

    /**
     * A request from the help page. The ticket is opened and a private link is emailed; the answer is the same either way.
     *
     * @param  array{name: string, email: string, phone?: string|null, title: string, details?: string|null}  $d
     * @param  array<int, mixed>  $photos  uploaded photos (Sprint 26-0)
     */
    public function submit(string $companyId, array $d, array $photos = []): void
    {
        $this->inWorkspace(function () use ($companyId, $d, $photos): void {
            $this->page($companyId);
            $email = mb_strtolower(trim($d['email']));
            $t = $this->desk->open($companyId, $d['title'], $d['details'] ?? null, 'normal', 'portal', mb_substr(trim($d['name']), 0, 120), $email,
                isset($d['phone']) && trim($d['phone']) !== '' ? mb_substr(trim($d['phone']), 0, 30) : null, null, null, null, true);
            $ref = $this->jobs->findForPlatform([$t->job_id])[$t->job_id] ?? throw new \LogicException('Ticket job missing.');
            Message::query()->create(['company_id' => $companyId, 'ticket_id' => $t->id, 'from' => 'client', 'author_name' => $t->requester_name ?? 'Client',
                'body' => trim(($d['title'])."\n\n".($d['details'] ?? '')), 'sent_via' => 'portal', 'attachment_ids' => $this->photos($t->job_id, $photos), 'created_at' => Carbon::now()]);
            $company = $this->organisations->companyNames()[$companyId] ?? 'Support';
            $this->mail->mailer($companyId)->to($email)->send(new DocumentEmail('ticket', "We’ve got your request {$ref->reference}", $company, $ref->reference,
                $t->requester_name ?? 'there', ["Thanks, we’ve got your request “{$ref->title}”. We’ll answer you here and by email.", 'Use this private link to see where it is or add something:'],
                null, 'See my request', $this->notices->url($companyId, $email, $t->requester_phone, "/{$ref->id}"), $this->organisations->mailBrand($companyId)->toView()['color'], null,
                $this->mail->from($companyId)));
        });
    }

    /** @return array<string, mixed> the requester's tickets with this company */
    public function home(string $token): array
    {
        return $this->withLink($token, function (ClientLink $l): array {
            $tickets = $this->ticketsFor($l)->orderByDesc('created_at')->limit(50)->get();
            $refs = $this->jobs->findForPlatform(array_values($tickets->pluck('job_id')->map(fn ($v): string => (string) $v)->all()));

            return [
                'company' => $this->organisations->companyNames()[$l->company_id] ?? '',
                'company_id' => $l->company_id,
                'tickets' => array_values($tickets->map(fn (Ticket $t): array => $this->summary($t, $refs[$t->job_id] ?? null))->filter(fn (array $r): bool => $r['reference'] !== null)->all()),
                // Sprint 28C: help written just for this client (their Wi-Fi, their printer).
                'articles' => $this->articles->forClients($l->company_id, array_values(array_unique(array_filter(array_map(fn ($r): ?string => $r->clientId, array_values($refs)))))),
            ];
        });
    }

    /** @return array<string, mixed> one ticket with its conversation */
    public function ticket(string $token, string $jobId): array
    {
        return $this->withLink($token, fn (ClientLink $l): array => $this->full($this->own($l, $jobId)));
    }

    /**
     * @param  array<int, mixed>  $photos  uploaded photos (Sprint 26-0)
     * @return array<string, mixed>
     */
    public function reply(string $token, string $jobId, string $body, array $photos = []): array
    {
        return $this->withLink($token, function (ClientLink $l) use ($jobId, $body, $photos): array {
            $t = $this->own($l, $jobId);
            $ref = $this->jobs->findForPlatform([$t->job_id])[$t->job_id] ?? throw new \LogicException('Ticket job missing.');
            $ids = $this->photos($t->job_id, $photos);
            $text = mb_substr(trim($body), 0, 8000);
            if ($text === '' && $ids === null) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Write something or add a photo.', ['errors' => ['body' => ['Write something or add a photo.']]]);
            }
            Message::query()->create(['company_id' => $t->company_id, 'ticket_id' => $t->id, 'from' => 'client', 'author_name' => $t->requester_name ?? 'Client',
                'body' => $text, 'sent_via' => 'portal', 'attachment_ids' => $ids, 'created_at' => Carbon::now()]);
            // Waiting on them, and they answered: the clock runs again. A fixed ticket they write about opens again.
            if (in_array($ref->statusKey, ['waiting', 'fixed'], true)) {
                $this->jobs->setStatus($ref->id, 'open', true);
            }
            $this->tellStaff($t, $ref->reference, $ref->title, $text !== '' ? mb_substr($text, 0, 300) : 'Added '.count($ids ?? []).' photo(s).');

            return $this->full($t->refresh());
        });
    }

    /** @return array<string, mixed> */
    public function rate(string $token, string $jobId, string $rating, ?string $comment): array
    {
        return $this->withLink($token, function (ClientLink $l) use ($jobId, $rating, $comment): array {
            $t = $this->own($l, $jobId);
            $this->saveRating($t, $rating, $comment);

            return $this->full($t->refresh());
        });
    }

    /** A rating button pressed on WhatsApp ("uwh:rate:<ticket>:<good|okay|bad>"). */
    public function fromWhatsApp(WhatsAppActionPressed $e): void
    {
        if (preg_match('/^uwh:rate:([0-9a-f-]{36}):(good|okay|bad)$/', $e->payload, $m) !== 1) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e, $m): void {
            $t = Ticket::query()->find($m[1]);
            // Only the number the ticket was asked from can rate it.
            if (! $t instanceof Ticket || $t->requester_phone === null || self::digits($t->requester_phone) !== self::digits($e->phone)) {
                return;
            }
            $this->saveRating($t, $m[2], null);
            $this->whatsapp->reply($t->company_id, $e->phone, $m[2] === 'bad'
                ? 'Thanks for telling us. Someone will look at what went wrong and get back to you.' : 'Thanks for letting us know!');
        });
    }

    /**
     * The client wrote again on the email or WhatsApp conversation a ticket came from (Sprint 26-0):
     * it shows on the ticket, and a ticket waiting on them or already fixed opens again.
     */
    public function fromInbox(MessageReceived $e): void
    {
        if ($e->jobId === null || $e->newConversation) {
            return;
        }
        $this->onTicket($e->groupId, $e->jobId, function (Ticket $t, JobRef $ref) use ($e): void {
            $m = $this->notices->inboxMessage($ref->id, $e->messageId);
            if ($m === null || $m['direction'] !== 'in' || Message::query()->where('ticket_id', $t->id)->where('inbox_message_id', $e->messageId)->exists()) {
                return;
            }
            Message::query()->create(['company_id' => $t->company_id, 'ticket_id' => $t->id, 'from' => 'client', 'author_name' => $t->requester_name ?? $m['author'],
                'body' => $m['body'], 'sent_via' => $m['channel'], 'inbox_message_id' => $e->messageId, 'created_at' => Carbon::now()]);
            if (in_array($ref->statusKey, ['waiting', 'fixed'], true)) {
                $this->jobs->setStatus($ref->id, 'open', true);
            }
        });
    }

    /** Someone answered the client from the Inbox: the answer shows on the ticket too (Sprint 26-0). */
    public function fromInboxReply(ReplySent $e): void
    {
        $this->onTicket($e->groupId, $e->jobId, function (Ticket $t, JobRef $ref) use ($e): void {
            $m = $this->notices->inboxMessage($ref->id, $e->messageId);
            if ($m === null || Message::query()->where('ticket_id', $t->id)->where('inbox_message_id', $e->messageId)->exists()) {
                return;
            }
            $name = $e->userId !== null ? ($this->people->names([$e->userId])[$e->userId] ?? $m['author']) : $m['author'];
            Message::query()->create(['company_id' => $t->company_id, 'ticket_id' => $t->id, 'from' => 'staff', 'author_name' => $name, 'user_id' => $e->userId,
                'body' => $m['body'], 'sent_via' => $m['channel'], 'inbox_message_id' => $e->messageId, 'created_at' => Carbon::now()]);
            if ($ref->statusKey === 'new') {
                $this->jobs->setStatus($ref->id, 'open', true);
            }
        });
    }

    /**
     * Stores a client's photos on the ticket's job (at most 5) and returns their ids, or null for none.
     *
     * @param  array<int, mixed>  $photos
     * @return list<string>|null
     */
    private function photos(string $jobId, array $photos): ?array
    {
        $ids = [];
        foreach (array_slice($photos, 0, self::MAX_PHOTOS) as $p) {
            if ($p instanceof UploadedFile) {
                $ids[] = $this->jobs->addClientFile($jobId, $p);
            }
        }

        return $ids === [] ? null : $ids;
    }

    /** @param \Closure(Ticket, JobRef): void $fn */
    private function onTicket(string $groupId, string $jobId, \Closure $fn): void
    {
        $companies = $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($groupId, $companies), function () use ($jobId, $fn): void {
            $t = Ticket::query()->where('job_id', $jobId)->first();
            $ref = $t instanceof Ticket ? ($this->jobs->findForPlatform([$jobId])[$jobId] ?? null) : null;
            if ($t instanceof Ticket && $ref !== null) {
                $fn($t, $ref);
            }
        });
    }

    // --- helpers ---

    private function saveRating(Ticket $t, string $rating, ?string $comment): void
    {
        if (! in_array($rating, Ticket::RATINGS, true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Pick good, okay or not good.', ['errors' => ['rating' => ['Pick one.']]]);
        }
        $ref = $this->jobs->findForPlatform([$t->job_id])[$t->job_id] ?? null;
        if ($ref === null || $ref->isOpen()) {
            throw new ProblemException(409, 'conflict', 'Not fixed yet', 'You can rate this once it’s fixed.');
        }
        $t->forceFill(['rating' => $rating, 'rating_comment' => $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 1000) : $t->rating_comment, 'rated_at' => Carbon::now()])->save();
        $this->audit->record('desk.ticket.rated', 'job', $t->job_id, $t->company_id, ['after' => ['rating' => $rating]]);
        if ($rating === 'bad') {
            $this->tellStaff($t, $ref->reference, $ref->title, 'Rated it “not good”'.($t->rating_comment !== null ? ': '.$t->rating_comment : '.'), true);
        }
    }

    private function tellStaff(Ticket $t, string $reference, string $title, string $text, bool $unhappy = false): void
    {
        $ref = $this->jobs->findForPlatform([$t->job_id])[$t->job_id] ?? null;
        $to = array_values(array_unique(array_filter([$ref?->ownerId, $t->created_by])));
        if ($to === [] || $ref === null) {
            return;
        }
        $this->people->notify($to, (new TicketNews($unhappy, $t->requester_name ?? 'The client', $reference, $title, $text,
            $this->webUrl($t->company_id, '/jobs/'.$t->job_id)))->withBrand($this->organisations->mailBrand($t->company_id)));
    }

    /** @return Builder<Ticket> */
    private function ticketsFor(ClientLink $l): Builder
    {
        return Ticket::query()->where('company_id', $l->company_id)->where(function ($q) use ($l): void {
            $q->whereRaw('1 = 0');
            if ($l->email !== null) {
                $q->orWhere('requester_email', $l->email);
            }
            if ($l->phone !== null) {
                $q->orWhere('requester_phone', $l->phone);
            }
        });
    }

    private function own(ClientLink $l, string $jobId): Ticket
    {
        $t = $this->ticketsFor($l)->where('job_id', $jobId)->first();

        return $t instanceof Ticket ? $t : throw new ProblemException(404, 'not_found', 'Not found', 'That request isn’t available.');
    }

    /** @return array<string, mixed> */
    private function summary(Ticket $t, ?JobRef $ref): array
    {
        return ['id' => $t->job_id, 'reference' => $ref?->reference, 'title' => $ref?->title, 'status' => self::words($ref?->statusKey), 'open' => $ref?->isOpen() ?? false,
            'created_at' => $t->created_at->toIso8601String(), 'rating' => $t->rating];
    }

    /** @return array<string, mixed> */
    private function full(Ticket $t): array
    {
        $ref = $this->jobs->findForPlatform([$t->job_id])[$t->job_id] ?? throw new \LogicException('Ticket job missing.');

        return $this->summary($t, $ref) + [
            'messages' => Message::present(array_values(Message::query()->where('ticket_id', $t->id)->orderBy('created_at')->limit(300)->get()->all()),
                fn (array $ids): array => $this->jobs->fileLinks($ids, $t->job_id), false),
            'can_rate' => ! $ref->isOpen(),
            'rating_comment' => $t->rating_comment,
        ];
    }

    /** Status words a client understands. */
    public static function words(?string $status): string
    {
        return match ($status) {
            'new' => 'Received',
            'open', 'on_job' => 'We’re working on it',
            'waiting' => 'Waiting for your answer',
            'fixed' => 'Fixed',
            default => 'Received',
        };
    }

    private static function digits(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone) ?? '';

        return str_starts_with($d, '0') ? '27'.substr($d, 1) : $d;
    }

    /**
     * @template T
     *
     * @param  \Closure(ClientLink): T  $work
     * @return T
     */
    private function withLink(string $token, \Closure $work): mixed
    {
        return $this->inWorkspace(function () use ($token, $work): mixed {
            $l = strlen($token) === 48 ? ClientLink::query()->where('token_hash', hash('sha256', $token))->first() : null;
            if (! $l instanceof ClientLink || $l->expires_at->isPast()) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more. Ask for help again and we’ll email you a new one.');
            }
            if ($l->last_used_at === null || $l->last_used_at->lt(Carbon::now()->subMinutes(10))) {
                $l->forceFill(['last_used_at' => Carbon::now()])->save();
            }

            return $work($l);
        });
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inWorkspace(\Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()), $work);
    }

    private function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }
}
