<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqStaff;

/**
 * A website page for each industry (Sprint 55E, ADR-0157), built from the industry packs
 * themselves: the job types, checks and modules a company really gets, and what is not
 * included. Only facts from the packs; no invented numbers or customers. Pages start as
 * drafts unless HQ asks to publish, and a page HQ already has is never overwritten.
 */
final readonly class SiteIndustryPages
{
    /** key => [slug, title (30–60 characters), search phrase, colour] */
    public const PAGES = [
        'it-services' => ['it-support-software', 'IT support software for South African IT companies', 'IT support software', 'indigo'],
        'software' => ['software-agency-project-management', 'Project and support software for SA software teams', 'software project management', 'sky'],
        'legal' => ['practice-management-attorneys-accountants', 'Practice management for SA attorneys and accountants', 'practice management software', 'indigo'],
        'construction' => ['construction-management-software', 'Construction management software for SA builders', 'construction management software', 'amber'],
        'property' => ['property-management-software', 'Property management software for South Africa', 'property management software', 'emerald'],
        'logistics' => ['transport-logistics-software', 'Transport and logistics software for South Africa', 'logistics software', 'sky'],
        'retail' => ['retail-shop-management-software', 'Shop management software for South African retailers', 'retail management software', 'rose'],
        'hospitality' => ['restaurant-management-software', 'Restaurant and hospitality software for South Africa', 'restaurant management software', 'amber'],
        'healthcare' => ['medical-practice-management-software', 'Practice software for South African healthcare teams', 'medical practice software', 'emerald'],
        'education' => ['school-ecd-management-software', 'School and ECD centre management for South Africa', 'school management software', 'sky'],
        'manufacturing' => ['manufacturing-workshop-software', 'Workshop and factory software for South Africa', 'manufacturing software', 'indigo'],
        'wholesale' => ['wholesale-distribution-software', 'Wholesale and distribution software for South Africa', 'wholesale software', 'amber'],
        'security' => ['security-company-management-software', 'Security company software: guards, sites, incidents', 'security company software', 'rose'],
        'facilities' => ['facilities-cleaning-management-software', 'Facilities and cleaning company software for SA', 'cleaning company software', 'emerald'],
        'agriculture' => ['farm-management-software', 'Farm management software for South African farmers', 'farm management software', 'emerald'],
        'solar' => ['solar-installer-software', 'Solar and electrical installer software for SA', 'solar installer software', 'amber'],
    ];

    private const MODULES = [
        'devices' => ['Client devices', 'Every laptop, printer and server per client, with warranty dates and history.'],
        'desk' => ['Service desk', 'Requests from WhatsApp and email become tickets with a time target.'],
        'site' => ['Site logs and snags', 'Daily site logs and snag lists from the phone, also without signal.'],
        'property' => ['Leases and repairs', 'Tenants, leases, inspections and repairs approved by owners in one tap.'],
        'delivery' => ['Deliveries', 'Dispatch board, driver app and proof of delivery with photos and signatures.'],
        'stock' => ['Stock', 'Stock on hand, low-stock warnings and counts.'],
        'purchasing' => ['Buying', 'Purchase orders approved by amount, sent to suppliers.'],
        'compliance' => ['Compliance checks', 'Checklists on the phone with photos, due dates and reminders.'],
        'bookings' => ['Bookings', 'Online bookings and reminders on WhatsApp.'],
        'assets' => ['Assets and vehicles', 'Equipment, services due and a SARS logbook for vehicles.'],
        'field' => ['Field service', 'Jobs on technicians’ phones with photos, signatures and an invoice when done.'],
        'contracts' => ['Contracts', 'Contracts with renewal dates and reminders.'],
    ];

    private const CHECKS = [
        'store-opening' => 'store opening', 'fire-equipment' => 'fire equipment', 'first-aid' => 'first aid', 'fridge-temps' => 'fridge temperatures',
        'kitchen-clean' => 'kitchen cleaning', 'cold-chain' => 'cold chain', 'infection-control' => 'infection control', 'school-safety' => 'school grounds safety',
        'machine-guards' => 'machine guards', 'forklift' => 'forklift', 'ohs-walk' => 'health and safety walk', 'warehouse-safety' => 'warehouse safety',
        'guard-patrol' => 'guard patrols', 'cleaning-round' => 'cleaning rounds', 'chemical-store' => 'chemical store', 'heights-and-electrical' => 'working at heights and electrical',
    ];

    public function __construct(private SitePages $pages) {}

    /** @return array{created: int, skipped: int} */
    public function create(bool $publish, ?HqStaff $staff = null): array
    {
        $created = 0;
        $skipped = 0;
        foreach (self::PAGES as $key => $meta) {
            $pack = config("uwh.industry_packs.{$key}");
            if (! is_array($pack) || HqSitePage::query()->where('kind', 'page')->where('slug', $meta[0])->exists()) {
                $skipped++;

                continue;
            }
            $page = $this->pages->save(null, $this->build($key, $pack), $staff);
            if ($publish) {
                $this->pages->publish($page, $staff);
            }
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @param  array<mixed>  $pack
     * @return array{kind: string, slug: string, title: string, description: string, keyword: string, blocks: list<array<string, mixed>>}
     */
    public function build(string $key, array $pack): array
    {
        [$slug, $title, $keyword, $tone] = self::PAGES[$key];
        $name = (string) ($pack['name'] ?? $title);
        $summary = rtrim((string) ($pack['description'] ?? ''), '.');
        $jobs = array_values(array_filter((array) ($pack['job_types'] ?? []), 'is_array'));
        $modules = array_values(array_filter(array_map(fn (mixed $m): ?array => is_string($m) ? (self::MODULES[$m] ?? null) : null, (array) ($pack['modules'] ?? []))));
        $checks = array_values(array_filter(array_map(fn (mixed $c): ?string => is_string($c) ? (self::CHECKS[$c] ?? null) : null, (array) ($pack['checks'] ?? []))));
        $notIncluded = array_values(array_filter((array) ($pack['not_included'] ?? []), 'is_string'));
        $lower = mb_strtolower($name);
        $summaryInline = mb_strtolower(mb_substr($summary, 0, 1)).mb_substr($summary, 1);

        $jobCards = array_map(function (array $j): array {
            $labels = array_map(fn (mixed $f): string => is_array($f) ? (string) ($f['label'] ?? '') : '', (array) ($j['fields'] ?? []));
            $labels = array_values(array_filter($labels));

            return ['title' => (string) ($j['name'] ?? 'Job'), 'text' => $labels === [] ? 'With an owner, a deadline and a status.' : 'Ready with: '.implode(', ', $labels).'.'];
        }, array_slice($jobs, 0, 4));

        $why = "Most {$lower} in South Africa run on WhatsApp groups, phone calls, email and spreadsheets. It works until it doesn’t: a client request scrolls away, nobody knows who is handling a job, approvals wait for the owner to be back at a desk, and invoices go out late.\n\n"
            ."Unified Work Hub puts all of it in one place for {$lower}: {$summaryInline}. Your clients keep using WhatsApp and email. Your team gets one list of work with an owner and a deadline for everything, on the web and on the phone.";
        $checksText = $checks === [] ? '' : "\n\n**Checks on the phone, included:** ".implode(', ', $checks).'. Each with photos, who did it and a reminder when one is due.';

        $faq = [
            ['q' => "Is Unified Work Hub set up for {$lower}?", 'a' => "Yes. Choose “{$name}” when you start, or describe your business in a sentence, and the job types, checks and workflows on this page are ready in about a minute. You can change all of it."],
            ['q' => 'Do my clients need to download an app?', 'a' => 'No. Clients message you on WhatsApp or email as they do now. Clients, suppliers and contractors you invite join free.'],
            ['q' => 'Is our information kept in South Africa?', 'a' => 'Yes. Data is hosted in South Africa and the hub is built for POPIA, with roles that control who sees what.'],
            ['q' => 'What does it cost to try?', 'a' => 'Nothing for 30 days, with no card needed. Prices are per person a month in rand.'],
        ];
        if ($notIncluded !== []) {
            $faq[] = ['q' => 'What doesn’t it do?', 'a' => 'To be clear up front: '.mb_strtolower(implode('; ', $notIncluded), 'UTF-8').'.'];
        }

        $blocks = [
            ['type' => 'hero', 'tone' => $tone, 'eyebrow' => $name, 'title' => $title, 'accent' => '', 'body' => "{$summary}. One hub for WhatsApp, email, jobs, approvals and invoices, set up for how {$lower} work.", 'cta_label' => 'Start free for 30 days', 'cta_url' => '/sign-up'],
            ['type' => 'text', 'heading' => 'Why '.$keyword.' matters', 'markdown' => $why.$checksText],
        ];
        if ($jobCards !== []) {
            $blocks[] = ['type' => 'features', 'heading' => 'Job types ready from day one', 'intro' => 'Each with the fields you need, statuses and a time target.', 'items' => $jobCards];
        }
        if ($modules !== []) {
            $blocks[] = ['type' => 'features', 'heading' => 'Included for '.$lower, 'intro' => 'Switched on when you choose this industry.', 'items' => array_map(fn (array $m): array => ['title' => $m[0], 'text' => $m[1]], array_slice($modules, 0, 8))];
        }
        $blocks[] = ['type' => 'steps', 'heading' => 'How it works', 'items' => [
            ['title' => 'Describe your business', 'text' => 'In a sentence. Your hub is set up with the right job types and checks.'],
            ['title' => 'Connect WhatsApp and email', 'text' => 'Requests arrive in one inbox and go to the right person.'],
            ['title' => 'Work from the phone', 'text' => 'Jobs, approvals and checks in the app, also without signal.'],
            ['title' => 'Quote, invoice, get paid', 'text' => 'With 15% VAT, signed on WhatsApp, paid by link.'],
        ]];
        $blocks[] = ['type' => 'faq', 'heading' => 'Questions '.$lower.' ask', 'items' => $faq];
        $blocks[] = ['type' => 'cta', 'title' => 'See your hub in a minute', 'body' => "Try Unified Work Hub free for 30 days, set up for {$lower}.", 'label' => 'Start free', 'url' => '/sign-up'];

        $description = mb_substr("{$summary}. WhatsApp, jobs, approvals and invoices in one hub. Free for 30 days.", 0, 160);

        return ['kind' => 'page', 'slug' => $slug, 'title' => $title, 'description' => $description, 'keyword' => $keyword, 'blocks' => $blocks];
    }
}
