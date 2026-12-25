<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSecurityReport;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Notifications\SecurityReportMail;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The security bug bounty (Sprint 46B, ADR-0132). Anyone reports from the
 * public security page; HQ triages and fixes; a confirmed finding earns a
 * reward by severity; reporters who agree are thanked by name.
 */
final readonly class SecurityReports
{
    /** Default rewards by severity, in cents. */
    public const REWARDS = ['low' => 100000, 'medium' => 500000, 'high' => 1500000, 'critical' => 4000000];

    public function __construct(private HqAudit $audit) {}

    /**
     * @param  array{name: string, email: string, title: string, details: string, affected?: string|null, credit?: bool}  $in
     */
    public function submit(array $in, string $ip): string
    {
        $key = 'security-report:'.$ip;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);
        do {
            $reference = 'SEC-'.strtoupper(Str::random(5));
        } while (HqSecurityReport::query()->where('reference', $reference)->exists());
        $report = HqSecurityReport::query()->create(['reference' => $reference, 'reporter_name' => trim(strip_tags($in['name'])), 'reporter_email' => mb_strtolower(trim($in['email'])),
            'title' => trim(strip_tags($in['title'])), 'details' => trim(strip_tags($in['details'])), 'affected' => isset($in['affected']) ? mb_substr(trim(strip_tags($in['affected'])), 0, 300) : null,
            'credit_name' => ($in['credit'] ?? false) ? mb_substr(trim(strip_tags($in['name'])), 0, 120) : null]);
        Notification::route('mail', $report->reporter_email)->notify(new SecurityReportMail($reference, 'new'));

        return $reference;
    }

    /** @return list<array<string, mixed>> */
    public function list(?string $status): array
    {
        return array_values(HqSecurityReport::query()->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByRaw("case status when 'new' then 0 when 'triaging' then 1 when 'valid' then 2 else 3 end")->latest()->limit(200)->get()
            ->map(fn (HqSecurityReport $r): array => $this->present($r))->all());
    }

    /**
     * @param  array{status: string, severity?: string|null, reward_minor?: int|null, note?: string|null, paid?: bool}  $in
     * @return array<string, mixed>
     */
    public function answer(string $id, array $in, HqStaff $staff): array
    {
        $report = HqSecurityReport::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That report doesn’t exist.');
        $severity = $in['severity'] ?? $report->severity;
        $earns = in_array($in['status'], ['valid', 'fixed'], true);
        if ($earns && $severity === null) {
            throw new ProblemException(422, 'needs-severity', 'Choose how serious it is', 'A confirmed report needs a severity, so the reward is right.');
        }
        $reward = $earns ? ($in['reward_minor'] ?? $report->reward_minor ?? self::REWARDS[$severity] ?? null) : null;
        $changed = $report->status !== $in['status'];
        $report->forceFill(['status' => $in['status'], 'severity' => $severity, 'reward_minor' => $reward, 'note' => $in['note'] ?? $report->note, 'handled_by' => $staff->id,
            'fixed_at' => $in['status'] === 'fixed' ? ($report->fixed_at ?? now()) : $report->fixed_at,
            'paid_at' => ($in['paid'] ?? false) && $reward !== null ? ($report->paid_at ?? now()) : $report->paid_at])->save();
        $this->audit->record('hq.security_report.answered', 'security_report', $report->id, ['after' => ['status' => $report->status, 'severity' => $severity, 'reward' => $reward]], $staff);
        if ($changed) {
            Notification::route('mail', $report->reporter_email)->notify(new SecurityReportMail($report->reference, $report->status, $in['note'] ?? null, $earns && in_array($in['status'], ['valid', 'fixed'], true) && $report->paid_at === null ? $reward : null));
        }

        return $this->present($report);
    }

    /**
     * The public hall of thanks: fixed reports whose reporters agreed to be named. No details of the finding.
     *
     * @return list<array{name: string, month: string, severity: string|null}>
     */
    public function thanks(): array
    {
        return array_values(HqSecurityReport::query()->where('status', 'fixed')->whereNotNull('credit_name')->orderByDesc('fixed_at')->limit(100)->get()
            ->map(fn (HqSecurityReport $r): array => ['name' => (string) $r->credit_name, 'month' => ($r->fixed_at ?? $r->created_at)->format('Y-m'), 'severity' => $r->severity])->all());
    }

    /** @return array<string, mixed> */
    private function present(HqSecurityReport $r): array
    {
        return ['id' => $r->id, 'reference' => $r->reference, 'reporter_name' => $r->reporter_name, 'reporter_email' => $r->reporter_email, 'title' => $r->title, 'details' => $r->details,
            'affected' => $r->affected, 'status' => $r->status, 'severity' => $r->severity, 'reward_minor' => $r->reward_minor, 'paid_at' => $r->paid_at?->toIso8601String(),
            'credit_name' => $r->credit_name, 'note' => $r->note, 'created_at' => $r->created_at->toIso8601String(), 'fixed_at' => $r->fixed_at?->toIso8601String()];
    }
}
