<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Setup\Models\Baseline;
use App\Support\Http\ProblemException;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Settings → Pilot results (Sprint 50, ADR-0143): each company's starting point beside
 * go-live day and the latest measurement, the weekly trend, and the owner's answers at the
 * end of the pilot, as a page and a PDF report to share.
 */
final readonly class PilotResults
{
    /**
     * What we compare: the owner's starting estimate (before), and what's measured now or answered at the end.
     *
     * @var array<string, array{label: string, unit: string, measured: string|null, after: string|null, lower_is_better: bool}>
     */
    public const COMPARE = [
        'enquiries_per_week' => ['label' => 'New enquiries or jobs a week', 'unit' => 'a week', 'measured' => 'jobs_created_7d', 'after' => null, 'lower_is_better' => false],
        'jobs_done_per_week' => ['label' => 'Jobs finished a week', 'unit' => 'a week', 'measured' => 'jobs_done_7d', 'after' => null, 'lower_is_better' => false],
        'late_percent' => ['label' => 'Jobs finished later than promised', 'unit' => '%', 'measured' => 'late_percent', 'after' => null, 'lower_is_better' => true],
        'approval_days' => ['label' => 'Days to get a quote or purchase approved', 'unit' => 'days', 'measured' => 'approval_wait_days', 'after' => 'approval_days', 'lower_is_better' => true],
        'first_reply_hours' => ['label' => 'Hours before a new enquiry gets a first answer', 'unit' => 'hours', 'measured' => null, 'after' => 'first_reply_hours', 'lower_is_better' => true],
        'admin_hours_per_week' => ['label' => 'Hours a week spent chasing, re-typing and searching', 'unit' => 'hours a week', 'measured' => null, 'after' => 'admin_hours_per_week', 'lower_is_better' => true],
    ];

    /** @var array<string, array{label: string, max: int}> */
    public const AFTER_QUESTIONS = [
        'first_reply_hours' => ['label' => 'Hours before a new enquiry gets a first answer now', 'max' => 720],
        'approval_days' => ['label' => 'Days to get a quote or purchase approved now', 'max' => 90],
        'admin_hours_per_week' => ['label' => 'Hours a week spent chasing, re-typing and searching now', 'max' => 10000],
        'recommend' => ['label' => 'How likely are you to recommend Unified Work Hub to another business? (0 to 10)', 'max' => 10],
    ];

    public function __construct(private Access $access, private AuthFactory $auth, private Organisations $organisations, private AuditTrail $audit) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $names = $this->organisations->companyNames();
        $mine = $this->companies();
        $rows = Baseline::query()->whereIn('company_id', $mine)->orderBy('taken_at')->get()->groupBy('company_id');
        $out = [];
        foreach ($mine as $id) {
            $list = $rows->get($id) ?? collect();
            $before = $list->where('kind', 'before')->last();
            $after = $list->where('kind', 'after')->last();
            $measured = $list->where('kind', 'measured')->values();
            $first = $measured->first();
            $latest = $measured->last();
            $compare = [];
            foreach (self::COMPARE as $key => $c) {
                $was = is_numeric($before?->values[$key] ?? null) ? (float) $before->values[$key] : null;
                $now = match (true) {
                    $c['after'] !== null && is_numeric($after?->values[$c['after']] ?? null) => (float) $after->values[$c['after']],
                    $c['measured'] !== null && is_numeric($latest?->values[$c['measured']] ?? null) => (float) $latest->values[$c['measured']],
                    default => null,
                };
                $source = $c['after'] !== null && is_numeric($after?->values[$c['after']] ?? null) ? 'answered' : ($now !== null ? 'measured' : null);
                $better = $was !== null && $now !== null && $was !== $now ? ($c['lower_is_better'] ? $now < $was : $now > $was) : null;
                $compare[] = ['key' => $key, 'label' => $c['label'], 'unit' => $c['unit'], 'before' => $was, 'now' => $now, 'source' => $source, 'better' => $better,
                    'change_percent' => $was !== null && $now !== null && $was > 0 ? (int) round(($now - $was) / $was * 100) : null];
            }
            $out[] = [
                'company_id' => $id, 'company' => $names[$id] ?? '',
                'before_on' => $before?->taken_at->toDateString(), 'go_live_on' => $first?->taken_at->toDateString(), 'latest_on' => $latest?->taken_at->toDateString(),
                'weeks' => $first !== null && $latest !== null ? (int) floor($first->taken_at->diffInDays($latest->taken_at) / 7) : 0,
                'compare' => $compare,
                'trend' => array_values($measured->map(fn (Baseline $b): array => ['on' => $b->taken_at->toDateString()] + array_intersect_key($b->values, array_flip(['jobs_done_7d', 'jobs_created_7d', 'late_percent', 'inbox_waiting_over_day', 'jobs_overdue'])))->all()),
                'after' => $after?->values, 'after_on' => $after?->taken_at->toDateString(),
                'improved' => count(array_filter($compare, fn (array $c): bool => $c['better'] === true)), 'compared' => count(array_filter($compare, fn (array $c): bool => $c['better'] !== null)),
            ];
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    public function saveAfter(string $companyId, array $values): void
    {
        if (! in_array($companyId, $this->companies(), true)) {
            throw new AuthorizationException('You can’t record results for this company.');
        }
        $clean = [];
        foreach (self::AFTER_QUESTIONS as $key => $q) {
            $v = $values[$key] ?? null;
            if ($v !== null && $v !== '') {
                if (! is_numeric($v) || (float) $v < 0 || (float) $v > $q['max']) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', "Use a number from 0 to {$q['max']}.", ['errors' => [$key => ["Use a number from 0 to {$q['max']}."]]]);
                }
                $clean[$key] = round((float) $v, 1);
            }
        }
        $changed = is_string($values['changed'] ?? null) ? trim(strip_tags($values['changed'])) : '';
        $clean['changed'] = $changed !== '' ? mb_substr($changed, 0, 500) : null;
        $id = $this->auth->guard()->id();
        Baseline::create(['company_id' => $companyId, 'kind' => 'after', 'values' => $clean, 'taken_by' => is_string($id) ? $id : null, 'taken_at' => now()]);
        $this->audit->record('setup.results.saved', 'company', $companyId, $companyId);
    }

    /** The results as a PDF to share with the team or the board. */
    public function pdf(): string
    {
        $group = $this->organisations->currentGroup()->name ?? 'Your workspace';
        $e = fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = fn (?float $v, string $unit): string => $v === null ? '—' : rtrim(rtrim(number_format($v, 1, '.', ' '), '0'), '.').($unit === '%' ? '%' : ' '.$unit);
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans";font-size:11pt;color:#0f172a}h1{font-size:20pt;margin:0 0 4pt}h2{font-size:14pt;margin:18pt 0 6pt;border-bottom:1pt solid #cbd5e1;padding-bottom:3pt}'
            .'table{width:100%;border-collapse:collapse}td,th{padding:5pt 6pt;border-bottom:0.5pt solid #e2e8f0;text-align:left}th{font-size:9pt;color:#475569}.good{color:#047857;font-weight:bold}.bad{color:#b91c1c;font-weight:bold}.muted{color:#64748b;font-size:9pt}</style></head><body>'
            .'<h1>Pilot results</h1><p class="muted">'.$e($group).' · '.$e(now('Africa/Johannesburg')->format('j F Y')).' · Before: the owner’s estimates. Now: measured by Unified Work Hub, or answered at the end of the pilot.</p>';
        foreach ($this->all() as $c) {
            $html .= '<h2>'.$e($c['company']).'</h2><p class="muted">'.($c['go_live_on'] !== null ? 'Live since '.$e($c['go_live_on']).' · '.$c['weeks'].' weeks measured' : 'Not measured yet')
                .($c['compared'] > 0 ? ' · better on '.$c['improved'].' of '.$c['compared'] : '').'</p><table><tr><th>What</th><th>Before</th><th>Now</th><th>Change</th></tr>';
            foreach ($c['compare'] as $row) {
                $cls = $row['better'] === true ? 'good' : ($row['better'] === false ? 'bad' : '');
                $html .= '<tr><td>'.$e($row['label']).'</td><td>'.$e($num($row['before'], $row['unit'])).'</td><td>'.$e($num($row['now'], $row['unit'])).($row['source'] === 'answered' ? ' <span class="muted">(answered)</span>' : '').'</td>'
                    .'<td class="'.$cls.'">'.($row['change_percent'] !== null ? ($row['change_percent'] > 0 ? '+' : '').$row['change_percent'].'%' : '—').'</td></tr>';
            }
            $html .= '</table>';
            if (is_array($c['after']) && is_string($c['after']['changed'] ?? null)) {
                $html .= '<p><strong>What changed most:</strong> '.$e($c['after']['changed']).'</p>';
            }
        }
        $html .= '</body></html>';
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([sys_get_temp_dir()]);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** @return list<string> */
    private function companies(): array
    {
        return array_values(array_filter($this->access->companiesWhere('setup.company.run'), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }
}
