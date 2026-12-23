<?php

declare(strict_types=1);

namespace App\Modules\Site\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Site\Models\SiteLog;
use App\Modules\Site\Permissions;
use App\Modules\Time\Contracts\JobHours;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Daily site logs (Sprint 27B, ADR-0068): weather, the crew (from timesheets),
 * deliveries, work done, issues and photos, filled in on a phone in under two
 * minutes, also without signal (the phone sends it later, once).
 */
final readonly class SiteLogs
{
    public const WEATHER = ['sunny', 'cloudy', 'rain', 'storm', 'wind', 'hot', 'cold'];

    public function __construct(private SiteAccess $site, private JobHours $hours, private AuditTrail $audit, private TenantContextManager $tenancy) {}

    /** @return array<string, mixed> */
    public function list(string $jobId): array
    {
        $job = $this->site->job($jobId);

        return ['can_write' => $this->site->can(Permissions::LOG, $job->companyId), 'crew_today' => $this->hours->onDay($job->id, Carbon::now('Africa/Johannesburg')->toDateString()),
            'logs' => array_values(SiteLog::query()->where('job_id', $job->id)->orderByDesc('log_date')->orderByDesc('created_at')->limit(60)->get()
                ->map(fn (SiteLog $l): array => $this->present($l))->all())];
    }

    /**
     * @param  array{log_date?: string|null, weather?: string|null, temp_c?: int|null, deliveries?: string|null, work_done?: string|null, issues?: string|null, client_ref?: string|null}  $d
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    public function add(string $jobId, array $d, array $photos): array
    {
        $job = $this->site->job($jobId);
        $this->site->assert(Permissions::LOG, $job->companyId, 'You can’t fill in site logs for this company.');
        $ref = $d['client_ref'] ?? null;
        if ($ref !== null && ($existing = SiteLog::query()->where('client_ref', $ref)->first()) !== null) {
            return $this->present($existing); // sent again after a lost answer: once is enough
        }
        $date = $d['log_date'] ?? Carbon::now('Africa/Johannesburg')->toDateString();
        $parsed = Carbon::createFromFormat('Y-m-d', $date);
        if ($parsed === null || $parsed->format('Y-m-d') !== $date || $parsed->isAfter(Carbon::now('Africa/Johannesburg')->endOfDay())) {
            throw $this->invalid('log_date', 'Choose today or a day before.');
        }
        $weather = $d['weather'] ?? null;
        if ($weather !== null && ! in_array($weather, self::WEATHER, true)) {
            throw $this->invalid('weather', 'Choose the weather.');
        }
        $text = fn (?string $s): ?string => $s !== null && trim($s) !== '' ? mb_substr(trim($s), 0, 4000) : null;
        if ($text($d['work_done'] ?? null) === null && $text($d['issues'] ?? null) === null && $text($d['deliveries'] ?? null) === null && $photos === []) {
            throw $this->invalid('work_done', 'Say what was done today, or add a photo.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $paths = array_map(fn (UploadedFile $f): string => $this->site->storePhoto($f, $context->groupId, $job->companyId, $job->id), array_slice($photos, 0, 10));
        $log = SiteLog::query()->create(['company_id' => $job->companyId, 'job_id' => $job->id, 'log_date' => $date, 'weather' => $weather,
            'temp_c' => isset($d['temp_c']) ? max(-20, min(55, (int) $d['temp_c'])) : null, 'crew' => $this->hours->onDay($job->id, $date),
            'deliveries' => $text($d['deliveries'] ?? null), 'work_done' => $text($d['work_done'] ?? null), 'issues' => $text($d['issues'] ?? null),
            'photos' => array_values($paths), 'client_ref' => $ref, 'created_by' => $this->site->me()]);
        $this->audit->record('site.log.added', 'job', $job->id, $job->companyId, ['after' => ['date' => $date]]);

        return $this->present($log);
    }

    /** @return array<string, mixed> */
    private function present(SiteLog $l): array
    {
        return ['id' => $l->id, 'log_date' => $l->log_date->toDateString(), 'weather' => $l->weather, 'temp_c' => $l->temp_c, 'crew' => $l->crew,
            'deliveries' => $l->deliveries, 'work_done' => $l->work_done, 'issues' => $l->issues, 'photos' => $this->site->photoUrls($l->photos),
            'created_at' => $l->created_at->toIso8601String()];
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
