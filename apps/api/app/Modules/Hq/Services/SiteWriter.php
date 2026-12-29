<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqSiteTopic;
use App\Support\Ai\LanguageModel;
use App\Support\Http\ProblemException;

/**
 * The AI content engine's writer (Sprint 55D, ADR-0156): drafts a page or blog post as blocks
 * from a topic, grounded in what the product really does. Drafts always wait for a person
 * (ADR-0011): nothing it writes is published by itself.
 */
final readonly class SiteWriter
{
    /** What the product does, so drafts never invent features, prices, customers or numbers. */
    public const FACTS = <<<'TXT'
    Unified Work Hub is one online hub for South African businesses and groups of companies. It is hosted in South Africa and built for POPIA.
    - Unified inbox: WhatsApp and email (Microsoft 365, Google, any IMAP account) for each company and the group; one tap turns a message into a job; saved replies; the cost of a WhatsApp is shown before sending.
    - Routing: requests go to the right company and person by channel, known client and words; a triage queue.
    - Jobs and workflows: every job has an owner, deadline and status; workflows built by drag and drop, typing or voice; recurring jobs.
    - Approvals by amount or type, done in the app, by email or on WhatsApp. Time targets counted in working hours and South African public holidays, with warnings and escalation.
    - Quotes with 15% VAT, accepted and signed on WhatsApp or online; tax invoices, credit notes, payment links (Paystack, PayFast), polite reminders.
    - Accounting per company: ledger, bank statement import and matching, VAT201, profit and loss, balance sheet, cash flow, budgets, group consolidation; optional sync with Xero, Sage and QuickBooks.
    - Payroll: PAYE, UIF and SDL with current SARS tables, payslips on the phone, EMP201, EMP501, IRP5; bank detail changes need a second person.
    - Leave with BCEA rules, approved in one tap on WhatsApp; staff records; timesheets.
    - Field service and deliveries: dispatch board, phone app that works without signal, photos, signatures, proof of delivery.
    - Stock, assets and vehicles (SARS logbook), compliance checks, contracts, expenses from a photo of the slip, online bookings, service desk.
    - Construction (variations approved on WhatsApp, site logs, snags), property management (leases, repairs, inspections), client IT (devices, support hours).
    - Groups of companies: each company keeps its brand, web address and invoices; shared clients, group rules, one dashboard.
    - My Buddy assistant answers and does tasks, always waiting for the person to confirm. Setup from a description of the business in a minute.
    - 30 days free, no card; money back on the first paid month; staff, clients and open jobs can be imported from spreadsheets. Clients, suppliers and contractors join free.
    TXT;

    public function __construct(private LanguageModel $model) {}

    public function available(): bool
    {
        return $this->model->available();
    }

    /**
     * @param  list<string>  $avoid  notes from rejected drafts
     * @return array{kind: string, slug: string, title: string, description: string, keyword: string|null, blocks: mixed}
     */
    public function draft(HqSiteTopic $topic, string $guidance, array $avoid = []): array
    {
        $kind = $topic->kind === 'blog' ? 'blog' : 'page';
        $length = $kind === 'blog'
            ? 'A blog post of 900 to 1400 words: a hero, then 3 to 5 "text" blocks with ## subheadings, numbered steps or a checklist, a short South African example, then 4 to 6 questions and answers, then a call to action.'
            : 'A landing page of 500 to 900 words: a hero with a button to /sign-up, big numbers only if they are plain facts about the product (never invented results), feature cards, numbered steps, 4 to 6 questions and answers, then a call to action.';
        $avoidText = $avoid === [] ? '' : "\nAvoid what people rejected before:\n- ".implode("\n- ", array_map(fn (string $n): string => mb_substr($n, 0, 200), array_slice($avoid, 0, 8)));
        $existing = HqSitePage::query()->latest()->limit(60)->pluck('title')->implode('; ');
        $system = <<<TXT
        You write website content for Unified Work Hub, for owners and managers of small and medium businesses in South Africa.
        Write in plain, warm, confident South African English: short sentences, active voice, everyday words, "you" for the reader. Use rand (R) and South African examples (towns, trades, SARS, BCEA, POPIA, load-shedding) where they fit.
        Help the reader first: answer the question fully and practically, so the page is worth reading even if they never sign up. Then show how Unified Work Hub helps.
        Only claim what is in the product facts. Never invent statistics, studies, customers, quotes, testimonials, awards, prices or legal advice. Tax and labour points must be general and accurate; suggest an accountant or the official source for specifics.
        {$length}
        Cards and steps sit four to a row on wide screens, so use 3, 4 or 8 items in them.
        Reply with JSON only, no other text:
        {"title": "30 to 60 characters, includes the main search phrase", "description": "70 to 160 characters", "slug": "lowercase-words-with-dashes", "keyword": "main search phrase", "blocks": [
          {"type": "hero", "tone": "emerald|indigo|amber|rose|sky", "eyebrow": "", "title": "", "accent": "", "body": "", "cta_label": "Start free", "cta_url": "/sign-up"},
          {"type": "text", "heading": "", "markdown": ""},
          {"type": "features", "heading": "", "intro": "", "items": [{"title": "", "text": ""}]},
          {"type": "steps", "heading": "", "items": [{"title": "", "text": ""}]},
          {"type": "stats", "heading": "", "items": [{"value": "", "label": ""}]},
          {"type": "faq", "heading": "", "items": [{"q": "", "a": ""}]},
          {"type": "cta", "title": "", "body": "", "label": "Start free", "url": "/sign-up"}
        ]}
        Product facts:
        {$this->facts()}
        TXT;
        $prompt = "Write a {$kind} about: {$topic->topic}".($topic->keyword ? "\nMain search phrase: {$topic->keyword}" : '')
            .($topic->audience ? "\nFor: {$topic->audience}" : '').($guidance !== '' ? "\nHQ guidance: ".mb_substr($guidance, 0, 1500) : '')
            .$avoidText."\nDon't repeat these existing titles: ".mb_substr($existing, 0, 3000);
        $raw = $this->model->complete($system, [['role' => 'user', 'content' => $prompt]], 7000);

        return $this->parse($raw, $kind, $topic->keyword);
    }

    /** @return list<array{kind: string, topic: string, keyword: string|null}> */
    public function proposeTopics(int $count = 10): array
    {
        $existing = HqSitePage::query()->latest()->limit(100)->pluck('title')->merge(HqSiteTopic::query()->latest()->limit(100)->pluck('topic'))->implode('; ');
        $system = 'You plan website content for Unified Work Hub, a business hub for South African small and medium businesses. Suggest topics South African owners search for, '
            .'that the product genuinely helps with. Mix practical how-to blog posts and landing pages for trades and needs. Reply with JSON only: '
            .'{"topics": [{"kind": "blog|page", "topic": "…", "keyword": "main search phrase"}]}'."\nProduct facts:\n".$this->facts();
        $raw = $this->model->complete($system, [['role' => 'user', 'content' => "Suggest {$count} new topics. Avoid these: ".mb_substr($existing, 0, 4000)]], 1500);
        $json = json_decode(self::jsonPart($raw), true);
        $out = [];
        foreach ((array) (is_array($json) ? ($json['topics'] ?? []) : []) as $t) {
            if (is_array($t) && is_string($t['topic'] ?? null) && trim($t['topic']) !== '') {
                $out[] = ['kind' => ($t['kind'] ?? '') === 'page' ? 'page' : 'blog', 'topic' => mb_substr(strip_tags($t['topic']), 0, 200),
                    'keyword' => is_string($t['keyword'] ?? null) ? mb_substr(strip_tags($t['keyword']), 0, 120) : null];
            }
        }

        return array_slice($out, 0, $count);
    }

    private function facts(): string
    {
        return self::FACTS;
    }

    /** @return array{kind: string, slug: string, title: string, description: string, keyword: string|null, blocks: mixed} */
    private function parse(string $raw, string $kind, ?string $keyword): array
    {
        $json = json_decode(self::jsonPart($raw), true);
        if (! is_array($json) || ! is_string($json['title'] ?? null) || ! is_array($json['blocks'] ?? null)) {
            throw new ProblemException(502, 'draft-unreadable', 'The draft didn’t come back in the right shape', 'Try again; the topic stays in the queue.');
        }

        return ['kind' => $kind, 'slug' => is_string($json['slug'] ?? null) ? $json['slug'] : '', 'title' => mb_substr((string) $json['title'], 0, 120),
            'description' => mb_substr(is_string($json['description'] ?? null) ? $json['description'] : (string) $json['title'], 0, 200),
            'keyword' => is_string($json['keyword'] ?? null) ? mb_substr($json['keyword'], 0, 120) : $keyword, 'blocks' => self::safeLinks($json['blocks'])];
    }

    /**
     * A drafted button link that isn't a page on this site or an https address goes to sign-up,
     * so one bad link doesn't throw away the whole draft.
     *
     * @param  array<mixed>  $blocks
     * @return array<mixed>
     */
    private static function safeLinks(array $blocks): array
    {
        foreach ($blocks as $i => $block) {
            if (! is_array($block)) {
                continue;
            }
            foreach (['cta_url', 'url'] as $link) {
                if (isset($block[$link]) && (! is_string($block[$link]) || ! SiteBlocks::safeUrl($block[$link]))) {
                    $blocks[$i][$link] = '/sign-up';
                }
            }
        }

        return $blocks;
    }

    private static function jsonPart(string $raw): string
    {
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');

        return $start === false || $end === false ? '' : substr($raw, $start, $end - $start + 1);
    }
}
