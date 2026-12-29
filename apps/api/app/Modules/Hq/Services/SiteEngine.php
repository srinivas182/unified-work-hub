<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqSiteTopic;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Notifications\SiteDraftsReady;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * The AI content engine (Sprint 55D, ADR-0156): every morning it drafts the day's pages and blog
 * posts from the topic queue, and HQ reviews them. It tops the queue up with suggested topics
 * when it runs low. It starts switched off until launch; HQ switches it on, change the daily numbers and guide the writing.
 */
final readonly class SiteEngine
{
    private const DEFAULTS = ['site.engine.enabled' => '0', 'site.engine.pages_per_day' => '2', 'site.engine.blogs_per_day' => '2', 'site.engine.guidance' => ''];

    /** Starter topics South African owners search for (55D); HQ adds and removes its own. */
    public const STARTERS = [
        ['blog', 'How to stop losing client requests in WhatsApp groups', 'WhatsApp for business South Africa'],
        ['blog', 'VAT201 for small businesses: a plain-language guide', 'VAT201 small business'],
        ['blog', 'BCEA leave explained for small employers', 'BCEA leave rules'],
        ['blog', 'Job cards on the phone: why paper job cards cost you money', 'digital job cards'],
        ['blog', 'How to get clients to pay invoices on time in South Africa', 'get invoices paid faster'],
        ['blog', 'Running several companies: how to see everything in one place', 'manage multiple companies'],
        ['blog', 'Working through load-shedding: keep field teams running offline', 'load-shedding business tips'],
        ['blog', 'POPIA for small businesses: what you must do with client information', 'POPIA small business'],
        ['blog', 'How to approve quotes and purchases from your phone', 'approve quotes on phone'],
        ['blog', 'PAYE, UIF and SDL: a payroll checklist for small employers', 'payroll checklist South Africa'],
        ['page', 'Job card and field service app for South African technicians', 'job card app South Africa'],
        ['page', 'WhatsApp shared inbox for South African businesses', 'WhatsApp shared inbox'],
        ['page', 'Invoicing software with VAT for South African small businesses', 'invoicing software South Africa'],
        ['page', 'Payroll software with SARS tables for small businesses', 'payroll software South Africa'],
        ['page', 'Leave management with BCEA rules built in', 'leave management software'],
        ['page', 'Approval workflows on WhatsApp for owners', 'approval workflow software'],
    ];

    public function __construct(private SiteWriter $writer, private SitePages $pages, private PlatformSettings $platform) {}

    /** @return array{enabled: bool, pages_per_day: int, blogs_per_day: int, guidance: string} */
    public function settings(): array
    {
        $rows = PlatformSetting::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all() + self::DEFAULTS;

        return ['enabled' => $rows['site.engine.enabled'] === '1', 'pages_per_day' => max(0, min(10, (int) $rows['site.engine.pages_per_day'])),
            'blogs_per_day' => max(0, min(10, (int) $rows['site.engine.blogs_per_day'])), 'guidance' => (string) $rows['site.engine.guidance']];
    }

    /** @param array{enabled: bool, pages_per_day: int, blogs_per_day: int, guidance: string} $values */
    public function saveSettings(array $values, HqStaff $staff): void
    {
        foreach (['site.engine.enabled' => $values['enabled'] ? '1' : '0', 'site.engine.pages_per_day' => (string) $values['pages_per_day'],
            'site.engine.blogs_per_day' => (string) $values['blogs_per_day'], 'site.engine.guidance' => mb_substr(strip_tags($values['guidance']), 0, 2000)] as $key => $value) {
            PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $staff->id]);
        }
    }

    public function available(): bool
    {
        // HQ keeps the AI key in its own settings (ADR-0043).
        if (! is_string(config('uwh.ai.anthropic_key')) || config('uwh.ai.anthropic_key') === '') {
            config(['uwh.ai.anthropic_key' => $this->platform->value('ai.anthropic_key')]);
        }

        return $this->writer->available();
    }

    /** One draft now, from the next topic of a kind (or a chosen topic). */
    public function draftOne(string $kind, ?HqSiteTopic $topic = null, ?HqStaff $staff = null): HqSitePage
    {
        if (! $this->available()) {
            throw new ProblemException(503, 'writer-unavailable', 'The AI writer is resting', 'Add the AI key under Platform keys → AI.');
        }
        $this->ensureTopics();
        $topic ??= HqSiteTopic::query()->where('status', 'queued')->where('kind', $kind)->oldest()->first();
        if ($topic === null) {
            throw new ProblemException(409, 'no-topics', 'No topics waiting', 'Add a topic to the queue first.');
        }
        $avoid = HqSitePage::query()->where('status', 'rejected')->whereNotNull('review_note')->latest()->limit(8)->pluck('review_note')->filter()->values()->all();
        $draft = $this->writer->draft($topic, $this->settings()['guidance'], array_values(array_map('strval', $avoid)));
        $page = $this->pages->save(null, $draft, $staff, 'ai', $topic->id);
        $topic->update(['status' => 'drafted']);

        return $page;
    }

    /** The morning run: today's drafts, then a note to the people who review them. */
    public function run(): int
    {
        $settings = $this->settings();
        if (! $settings['enabled'] || ! $this->available()) {
            return 0;
        }
        $made = 0;
        foreach (['page' => $settings['pages_per_day'], 'blog' => $settings['blogs_per_day']] as $kind => $perDay) {
            $today = HqSitePage::query()->where('source', 'ai')->where('kind', $kind)->where('created_at', '>=', now()->startOfDay())->count();
            for ($i = $today; $i < $perDay; $i++) {
                try {
                    $this->draftOne($kind);
                    $made++;
                } catch (\Throwable $e) {
                    Log::warning('Site draft not made.', ['kind' => $kind, 'error' => $e->getMessage()]);
                    break;
                }
            }
        }
        if ($made > 0) {
            $waiting = HqSitePage::query()->where('status', 'review')->count();
            $people = HqStaff::query()->whereNull('disabled_at')->get()->filter(fn (HqStaff $s): bool => HqAccess::allows($s, HqAccess::SITE_MANAGE));
            Notification::send($people, new SiteDraftsReady($made, $waiting));
        }

        return $made;
    }

    /** The starter topics the first time HQ opens the engine. */
    public function ensureTopicsWithoutAi(): bool
    {
        if (HqSiteTopic::query()->exists()) {
            return false;
        }
        foreach (self::STARTERS as [$kind, $topic, $keyword]) {
            HqSiteTopic::query()->create(['kind' => $kind, 'topic' => $topic, 'keyword' => $keyword, 'source' => 'human']);
        }

        return true;
    }

    /** Starters the first time; suggested topics when the queue runs low. */
    public function ensureTopics(): void
    {
        if ($this->ensureTopicsWithoutAi()) {
            return;
        }
        if (HqSiteTopic::query()->where('status', 'queued')->count() >= 6) {
            return;
        }
        try {
            foreach ($this->writer->proposeTopics() as $t) {
                HqSiteTopic::query()->create($t + ['source' => 'ai']);
            }
        } catch (\Throwable $e) {
            Log::warning('Site topics not suggested.', ['error' => $e->getMessage()]);
        }
    }
}
