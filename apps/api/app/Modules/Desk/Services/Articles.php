<?php

declare(strict_types=1);

namespace App\Modules\Desk\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Desk\Models\Article;
use App\Modules\Desk\Models\Message;
use App\Modules\Desk\Models\Ticket;
use App\Modules\Desk\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Ai\LanguageModel;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Help articles (Sprint 25C, ADR-0060). The AI drafts from a fixed ticket
 * after names, emails and numbers are taken out; a person with
 * `desk.article.publish` checks and publishes (ADR-0011). Published articles
 * show on the company's help page and are suggested on open tickets.
 */
final readonly class Articles
{
    public function __construct(
        private Jobs $jobs,
        private LanguageModel $ai,
        private People $people,
        private Access $access,
        private AuthFactory $auth,
        private AuditTrail $audit,
        private ClientDirectory $clients,
    ) {}

    /** @return array<string, mixed> drafts to check and published articles */
    public function list(string $companyId, ?string $q): array
    {
        $this->assertSee($companyId);
        $rows = $this->search(Article::query()->where('company_id', $companyId)->where('status', '!=', Article::ARCHIVED), $q)->orderByRaw("status = 'draft' desc")->orderByDesc('updated_at')->limit(200)->get();

        return ['company_id' => $companyId, 'can_publish' => $this->can(Permissions::ARTICLES, $companyId),
            'articles' => array_values($rows->map(fn (Article $a): array => $this->present($a, false))->all())];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $a = $this->find($id);

        return $this->present($a, true);
    }

    /**
     * The AI drafts an article from a fixed ticket: what was wrong and the steps that fixed it, without personal details.
     * If there's already an article like it, that's returned to update instead.
     *
     * @return array<string, mixed>
     */
    public function draftFromTicket(string $jobId): array
    {
        return $this->draftFrom([$jobId]);
    }

    /**
     * One article from several fixed tickets about the same question (Sprint 26-0, "questions that keep coming back").
     *
     * @param  list<string>  $jobIds
     * @return array<string, mixed>
     */
    public function draftFrom(array $jobIds): array
    {
        $jobIds = array_values(array_unique(array_slice($jobIds, 0, 10)));
        $refs = [];
        foreach ($jobIds as $id) {
            $ref = $this->jobs->find($id) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
            $refs[] = $ref;
        }
        if ($refs === []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose at least one ticket.', ['errors' => ['job_ids' => ['Choose at least one ticket.']]]);
        }
        $companyId = $refs[0]->companyId;
        $this->assertSee($companyId);
        foreach ($refs as $ref) {
            if ($ref->companyId !== $companyId) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose tickets from one company.', ['errors' => ['job_ids' => ['Choose tickets from one company.']]]);
            }
            if ($ref->isOpen()) {
                throw new ProblemException(409, 'conflict', 'Not fixed yet', 'Draft an article once the ticket is fixed, so it has the answer.');
            }
        }
        $existing = Article::query()->where('company_id', $companyId)->where(function ($w) use ($jobIds): void {
            foreach ($jobIds as $id) {
                $w->orWhereJsonContains('ticket_ids', $id);
            }
        })->first();
        if ($existing instanceof Article) {
            return ['article' => $this->present($existing, true), 'similar' => [], 'created' => false];
        }
        $tickets = Ticket::query()->whereIn('job_id', $jobIds)->get()->keyBy('job_id');
        $parts = [];
        $names = [];
        $hasAnswer = false;
        foreach ($refs as $ref) {
            $t = $tickets[$ref->id] ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
            $messages = Message::query()->where('ticket_id', $t->id)->orderBy('created_at')->limit(40)->get();
            $staff = $messages->where('from', 'staff')->pluck('body')->implode("\n---\n");
            $client = $messages->where('from', 'client')->pluck('body')->implode("\n---\n");
            $hasAnswer = $hasAnswer || trim($staff) !== '';
            $staffIds = array_values(array_unique(array_filter($messages->pluck('user_id')->map(fn ($v): string => (string) $v)->all())));
            $names = [...$names, ...array_values(array_filter([$t->requester_name, ...array_values($this->people->names($staffIds))]))];
            $parts[] = "Problem: {$ref->title}\n\nClient wrote:\n{$client}\n\nOur replies (how it was fixed):\n{$staff}";
        }
        if (! $hasAnswer) {
            throw new ProblemException(422, 'no_answer', 'No answer to learn from', 'There are no replies on this ticket that say how it was fixed. Write the article yourself, or answer the client first.');
        }
        $similar = $this->similar($companyId, $refs[0]->title, null);
        $source = self::redact(implode("\n\n=====\n\n", $parts), $names);

        [$title, $summary, $body, $fromAi] = $this->write($refs[0]->title, $source);
        $a = Article::query()->create(['company_id' => $companyId, 'status' => Article::DRAFT, 'title' => $title, 'summary' => $summary, 'body' => $body,
            'ticket_ids' => $jobIds, 'drafted_by_ai' => $fromAi, 'created_by' => $this->userId()]);
        $this->audit->record('desk.article.drafted', 'desk_article', $a->id, $companyId, ['after' => ['from_ticket' => implode(', ', array_map(fn ($r): string => $r->reference, $refs)), 'ai' => $fromAi]]);

        return ['article' => $this->present($a, true), 'similar' => $similar, 'created' => true];
    }

    /**
     * Questions that keep coming back (Sprint 26-0): fixed tickets from the last 90 days with no article yet,
     * grouped by similar wording. Groups of two or more, biggest first.
     *
     * @return list<array{title: string, count: int, tickets: list<array{id: string, reference: string, title: string}>}>
     */
    public function repeats(string $companyId): array
    {
        $this->assertSee($companyId);
        $jobIds = Ticket::query()->where('company_id', $companyId)->where('created_at', '>=', now()->subDays(90))->orderByDesc('created_at')->limit(400)->pluck('job_id')->all();
        $covered = [];
        foreach (Article::query()->where('company_id', $companyId)->pluck('ticket_ids') as $ids) {
            foreach ((array) $ids as $id) {
                $covered[(string) $id] = true;
            }
        }
        $refs = array_filter($this->jobs->findForPlatform(array_values(array_map('strval', $jobIds))), fn ($r): bool => ! $r->isOpen() && ! isset($covered[$r->id]));
        $groups = [];
        foreach ($refs as $ref) {
            $words = self::words($ref->title);
            if ($words === []) {
                continue;
            }
            $placed = false;
            foreach ($groups as &$g) {
                $common = count(array_intersect($g['words'], $words));
                if ($common / max(1, count(array_unique([...$g['words'], ...$words]))) >= 0.5 || ($common >= 2 && $common >= min(count($g['words']), count($words)) - 1)) {
                    $g['tickets'][] = ['id' => $ref->id, 'reference' => $ref->reference, 'title' => $ref->title];
                    $placed = true;
                    break;
                }
            }
            unset($g);
            if (! $placed) {
                $groups[] = ['words' => $words, 'tickets' => [['id' => $ref->id, 'reference' => $ref->reference, 'title' => $ref->title]]];
            }
        }
        $out = array_values(array_filter($groups, fn (array $g): bool => count($g['tickets']) >= 2));
        usort($out, fn (array $a, array $b): int => count($b['tickets']) <=> count($a['tickets']));

        return array_map(fn (array $g): array => ['title' => $g['tickets'][0]['title'], 'count' => count($g['tickets']), 'tickets' => array_slice($g['tickets'], 0, 10)], array_slice($out, 0, 10));
    }

    /** @return list<string> the words that carry meaning in a ticket title */
    private static function words(string $title): array
    {
        $stop = ['the', 'and', 'for', 'not', 'can', 'cant', 'won', 'wont', 'doesn', 'does', 'isn', 'with', 'our', 'my', 'any', 'all', 'from', 'when', 'please', 'help', 'issue', 'problem', 'working', 'work', 'again'];
        $out = [];
        foreach (preg_split('/[^a-z0-9]+/', mb_strtolower(str_replace(['-', '’', "'"], '', $title))) ?: [] as $w) {
            if (mb_strlen($w) > 2 && ! in_array($w, $stop, true)) {
                $out[] = preg_replace('/(ing|es|s)$/', '', $w) ?: $w;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array{title?: string, summary?: string|null, body?: string, client_id?: string|null}  $d
     * @return array<string, mixed>
     */
    public function save(?string $id, string $companyId, array $d): array
    {
        $a = $id !== null ? $this->find($id) : null;
        $this->assertSee($a->company_id ?? $companyId);
        $a ??= new Article(['company_id' => $companyId, 'status' => Article::DRAFT, 'ticket_ids' => [], 'created_by' => $this->userId(), 'body' => '']);
        if ($a->status === Article::PUBLISHED && ! $this->can(Permissions::ARTICLES, $a->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only people who publish articles can change a published one.');
        }
        $a->fill(array_filter(['title' => isset($d['title']) ? mb_substr(trim($d['title']), 0, 200) : null,
            'body' => isset($d['body']) ? mb_substr($d['body'], 0, 50000) : null], fn ($v): bool => $v !== null)
            + (array_key_exists('summary', $d) ? ['summary' => $d['summary'] !== null && trim($d['summary']) !== '' ? mb_substr(trim($d['summary']), 0, 300) : null] : []));
        if (array_key_exists('client_id', $d)) {
            // Sprint 28C: just for one client, who sees it on their own portal page.
            $client = $d['client_id'];
            if ($client !== null && ! isset($this->clients->names([$client])[$client])) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose one of your clients.', ['errors' => ['client_id' => ['Choose one of your clients.']]]);
            }
            $a->client_id = $client;
        }
        if (trim($a->title) === '' || trim($a->body) === '') {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'An article needs a title and the steps.', ['errors' => ['body' => ['Write the steps.']]]);
        }
        $a->save();

        return $this->present($a, true);
    }

    /** @return array<string, mixed> */
    public function publish(string $id, bool $publish): array
    {
        $a = $this->find($id);
        if (! $this->can(Permissions::ARTICLES, $a->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t publish help articles in this company.');
        }
        $a->fill($publish ? ['status' => Article::PUBLISHED, 'published_by' => $this->userId(), 'published_at' => Carbon::now()] : ['status' => Article::ARCHIVED])->save();
        $this->audit->record($publish ? 'desk.article.published' : 'desk.article.archived', 'desk_article', $a->id, $a->company_id, ['after' => ['title' => $a->title, 'ai' => $a->drafted_by_ai]]);

        return $this->present($a, true);
    }

    /**
     * Help articles for a ticket: published ones that may answer it while open, and whether its fix has an article yet.
     *
     * @return array{company_id: string, fixed: bool, drafted_id: string|null, articles: list<array<string, mixed>>}
     */
    public function forTicket(string $jobId): array
    {
        $ref = $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That ticket isn’t available.');
        $this->assertSee($ref->companyId);
        $drafted = Article::query()->where('company_id', $ref->companyId)->whereJsonContains('ticket_ids', $ref->id)->value('id');

        return ['company_id' => $ref->companyId, 'fixed' => ! $ref->isOpen(), 'drafted_id' => is_string($drafted) ? $drafted : null,
            'articles' => $ref->isOpen() ? $this->similar($ref->companyId, $ref->title, Article::PUBLISHED) : []];
    }

    /**
     * Published articles for the public help page (call inside the workspace's context).
     *
     * @return list<array<string, mixed>>
     */
    public function published(string $companyId, ?string $q): array
    {
        return array_values($this->search(Article::query()->where('company_id', $companyId)->where('status', Article::PUBLISHED)->whereNull('client_id'), $q)
            ->orderByDesc('helpful_yes')->orderByDesc('views')->limit($q !== null && trim($q) !== '' ? 8 : 12)->get()
            ->map(fn (Article $a): array => ['id' => $a->id, 'title' => $a->title, 'summary' => $a->summary])->all());
    }

    /**
     * Published articles just for these clients, for their own portal page (Sprint 28C).
     *
     * @param  list<string>  $clientIds
     * @return list<array<string, mixed>>
     */
    public function forClients(string $companyId, array $clientIds): array
    {
        if ($clientIds === []) {
            return [];
        }

        return array_values(Article::query()->where('company_id', $companyId)->where('status', Article::PUBLISHED)->whereIn('client_id', $clientIds)
            ->orderByDesc('updated_at')->limit(20)->get()->map(fn (Article $a): array => ['id' => $a->id, 'title' => $a->title, 'summary' => $a->summary, 'body' => $a->body])->all());
    }

    /** @return array<string, mixed>|null a published general article for the help page, counting the view */
    public function publicArticle(string $companyId, string $id): ?array
    {
        $a = Article::query()->where('company_id', $companyId)->where('status', Article::PUBLISHED)->whereNull('client_id')->find($id);
        if (! $a instanceof Article) {
            return null;
        }
        Article::query()->whereKey($a->id)->increment('views');

        return ['id' => $a->id, 'title' => $a->title, 'summary' => $a->summary, 'body' => $a->body, 'updated_at' => $a->updated_at->toIso8601String()];
    }

    public function vote(string $companyId, string $id, bool $helpful): void
    {
        Article::query()->where('company_id', $companyId)->where('status', Article::PUBLISHED)->whereKey($id)->increment($helpful ? 'helpful_yes' : 'helpful_no');
    }

    /**
     * Takes personal details out before anything goes to the AI: emails, phone numbers, ID-like numbers and the names we know.
     *
     * @param  list<string>  $names
     */
    public static function redact(string $text, array $names): string
    {
        $text = (string) preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = (string) preg_replace('/(?<!\w)(\+?27|0)(\s*-?\d){8,10}(?!\w)/', '[phone]', $text);
        $text = (string) preg_replace('/\b\d{13}\b/', '[number]', $text);
        foreach ($names as $n) {
            foreach (array_filter(preg_split('/\s+/', trim($n)) ?: [], fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array(mb_strtolower($w), ['mrs', 'miss', 'the'], true)) as $word) {
                $text = (string) preg_replace('/\b'.preg_quote($word, '/').'\b/iu', '[name]', $text);
            }
        }

        return $text;
    }

    // --- helpers ---

    /** @return array{0: string, 1: string|null, 2: string, 3: bool} */
    private function write(string $ticketTitle, string $source): array
    {
        $fallback = [mb_substr($ticketTitle, 0, 200), null, "## What’s wrong\n{$ticketTitle}\n\n## How to fix it\n1. \n\n(Write the steps from the ticket.)", false];
        if (! $this->ai->available()) {
            return $fallback;
        }
        try {
            $answer = $this->ai->complete(
                'You write short help articles for a South African IT support company’s clients, from a solved support ticket. '
                .'Use only what the ticket says; invent no steps, settings, prices or promises. Plain words, no jargon, second person. '
                .'Never include names, email addresses, phone numbers or anything about a specific client: the text may contain [name], [email], [phone] placeholders, leave them out. '
                .'Reply with JSON only: {"title": "question-style title a client would search", "summary": "one sentence", "body": "markdown with ## What’s wrong, ## How to fix it (numbered steps), ## Still stuck? (say to log a request)"}.',
                [['role' => 'user', 'content' => mb_substr($source, 0, 8000)]],
                1500,
            );
            $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/', '', $answer), true);
            if (! is_array($json) || ! is_string($json['title'] ?? null) || ! is_string($json['body'] ?? null) || trim($json['body']) === '') {
                return $fallback;
            }
            // A last check: nothing personal may come back.
            $body = self::redact((string) $json['body'], []);

            return [mb_substr(trim((string) $json['title']), 0, 200), is_string($json['summary'] ?? null) ? mb_substr(trim($json['summary']), 0, 300) : null, mb_substr($body, 0, 50000), true];
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /**
     * @param  Builder<Article>  $query
     * @return Builder<Article>
     */
    private function search(Builder $query, ?string $q): Builder
    {
        $q = trim((string) $q);
        if ($q === '') {
            return $query;
        }

        // Any of the words counts (clients type "wifi" for "Wi-Fi"); the best matches come first by votes and views.
        $words = array_values(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($q)) ?: [], fn (string $w): bool => mb_strlen($w) > 2));

        return $query->where(function ($w) use ($q, $words): void {
            if ($words !== []) {
                $w->whereRaw("to_tsvector('english', title || ' ' || coalesce(summary, '') || ' ' || body) @@ to_tsquery('english', ?)", [implode(' | ', array_slice($words, 0, 8))]);
            }
            $w->orWhere('title', 'ilike', '%'.addcslashes($q, '%_\\').'%');
        });
    }

    /** @return list<array<string, mixed>> */
    private function similar(string $companyId, string $text, ?string $status): array
    {
        $words = implode(' ', array_slice(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($text)) ?: [], fn (string $w): bool => mb_strlen($w) > 3), 0, 6));
        if ($words === '') {
            return [];
        }

        return array_values(Article::query()->where('company_id', $companyId)->when($status !== null, fn ($q) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', Article::ARCHIVED))
            ->whereRaw("to_tsvector('english', title || ' ' || coalesce(summary, '') || ' ' || body) @@ to_tsquery('english', ?)", [implode(' | ', explode(' ', $words))])
            ->orderByDesc('helpful_yes')->limit(5)->get()->map(fn (Article $a): array => ['id' => $a->id, 'title' => $a->title, 'summary' => $a->summary, 'status' => $a->status])->all());
    }

    /** @return array<string, mixed> */
    private function present(Article $a, bool $full): array
    {
        $refs = $full ? $this->jobs->findMany($a->ticket_ids) : [];

        return ['id' => $a->id, 'company_id' => $a->company_id, 'status' => $a->status, 'title' => $a->title, 'summary' => $a->summary,
            'client_id' => $a->client_id, 'client' => $a->client_id !== null ? ($this->clients->names([$a->client_id])[$a->client_id] ?? null) : null,
            'drafted_by_ai' => $a->drafted_by_ai, 'published_at' => $a->published_at?->toIso8601String(), 'updated_at' => $a->updated_at->toIso8601String(),
            'views' => $a->views, 'helpful_yes' => $a->helpful_yes, 'helpful_no' => $a->helpful_no]
            + ($full ? ['body' => $a->body, 'tickets' => array_values(array_map(fn ($r): array => ['id' => $r->id, 'reference' => $r->reference, 'title' => $r->title], $refs)),
                'can_publish' => $this->can(Permissions::ARTICLES, $a->company_id)] : []);
    }

    private function find(string $id): Article
    {
        $a = Article::query()->find($id);
        if (! $a instanceof Article || ! $this->canSee($a->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That article isn’t available.');
        }

        return $a;
    }

    private function assertSee(string $companyId): void
    {
        if (! $this->canSee($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t work on help articles in this company.');
        }
    }

    private function canSee(string $companyId): bool
    {
        return $this->can('work.job.create', $companyId) || $this->can(Permissions::ARTICLES, $companyId);
    }

    private function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    private function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }
}
