<?php

declare(strict_types=1);

namespace App\Modules\Field\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Field\Models\Report;
use App\Modules\Field\Models\Visit;
use App\Modules\Field\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A visit's job card, filled in on site (Sprint 42B, ADR-0119): the answers,
 * photos and the client's signature, checked against the card, and a service
 * report as a PDF the client can open from a private link.
 */
final readonly class Reports
{
    public function __construct(
        private FieldAccess $access,
        private Cards $cards,
        private Jobs $jobs,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private Filesystems $files,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * The card to fill in for a visit, and what's been sent so far.
     *
     * @return array{card: array<string, mixed>, report: array<string, mixed>|null}
     */
    public function forVisit(string $visitId): array
    {
        $v = $this->access->visit($visitId);
        $r = Report::query()->where('visit_id', $v->id)->first();

        return ['card' => $this->cards->forVisit($v), 'report' => $r instanceof Report ? $this->present($r, $v) : null];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @param  list<UploadedFile>  $photos
     * @param  list<string>  $photoFields  which question each photo answers
     * @return array<string, mixed>
     */
    public function submit(string $visitId, array $answers, array $photos, array $photoFields, ?string $signature, ?string $signedBy, ?string $clientRef): array
    {
        $v = $this->access->visit($visitId);
        if ($v->technician_id !== $this->access->me() && ! $this->access->can(Permissions::DISPATCH, $v->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'This visit isn’t yours.');
        }
        $existing = Report::query()->where('visit_id', $v->id)->first();
        if ($existing instanceof Report && $clientRef !== null && $existing->client_ref === $clientRef) {
            return $this->present($existing, $v); // the phone sent it again
        }
        if ($existing instanceof Report && ! in_array($v->status, Visit::OPEN, true)) {
            throw self::invalid('visit', 'This visit is finished and its job card was sent.');
        }
        $card = $this->cards->forVisit($v);
        $byField = [];
        foreach ($photos as $i => $file) {
            $byField[$photoFields[$i] ?? 'photos'][] = $file;
        }
        $clean = [];
        foreach ($card['fields'] as $f) {
            $key = (string) $f['key'];
            $value = $answers[$key] ?? null;
            $required = (bool) $f['required'];
            switch ($f['type']) {
                case 'photo':
                    if ($required && ($byField[$key] ?? []) === []) {
                        throw self::invalid($key, 'Add a photo for “'.$f['label'].'”.');
                    }

                    continue 2;
                case 'number':
                    if ($value === null || $value === '') {
                        $value = null;
                    } elseif (! is_numeric($value)) {
                        throw self::invalid($key, '“'.$f['label'].'” needs a number.');
                    } else {
                        $value = $value + 0;
                    }
                    break;
                case 'yes_no':
                    $value = $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    break;
                case 'choice':
                    $value = is_string($value) && in_array($value, (array) ($f['options'] ?? []), true) ? $value : null;
                    break;
                case 'checklist':
                    $value = array_values(array_intersect((array) ($f['options'] ?? []), is_array($value) ? array_map('strval', $value) : []));
                    if ($required && count($value) < count((array) ($f['options'] ?? []))) {
                        throw self::invalid($key, 'Tick every item in “'.$f['label'].'”.');
                    }
                    break;
                default:
                    $value = is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, $f['type'] === 'longtext' ? 4000 : 300) : null;
            }
            if ($required && ($value === null || $value === [])) {
                throw self::invalid($key, 'Fill in “'.$f['label'].'”.');
            }
            $clean[$key] = $value;
        }
        $signature = $signature !== null && trim($signature) !== '' ? trim($signature) : null;
        if ($signature !== null && (strlen($signature) > 20000 || preg_match('/^[ML0-9 .,-]+$/', $signature) !== 1)) {
            throw self::invalid('signature', 'The signature didn’t come through. Ask them to sign again.');
        }
        $signedBy = $signedBy !== null && trim($signedBy) !== '' ? mb_substr(trim($signedBy), 0, 120) : null;
        if ($card['signature'] === 'required' && ($signature === null || $signedBy === null)) {
            throw self::invalid('signature', 'Ask the client to sign and type their name.');
        }
        if ($card['signature'] === 'off') {
            [$signature, $signedBy] = [null, null];
        }
        $paths = [];
        foreach ($byField as $field => $list) {
            foreach ($list as $file) {
                $paths[] = ['path' => $this->store($file, $v), 'field' => (string) $field];
            }
        }
        $r = DB::transaction(function () use ($existing, $v, $card, $clean, $paths, $signature, $signedBy, $clientRef): Report {
            $values = ['company_id' => $v->company_id, 'visit_id' => $v->id, 'template_name' => $card['name'], 'fields' => $card['fields'], 'answers' => $clean,
                'photos' => $paths, 'signature' => $signature, 'signed_by' => $signedBy, 'submitted_by' => $this->access->me(), 'client_ref' => $clientRef, 'submitted_at' => Carbon::now()];
            if ($existing instanceof Report) {
                $existing->fill($values)->save();

                return $existing;
            }

            return Report::query()->create($values);
        });
        $this->audit->record('field.card.sent', 'job', $v->job_id, $v->company_id, ['after' => ['visit' => $v->id, 'photos' => count($paths), 'signed' => $signature !== null]]);
        $this->jobs->note($v->job_id, 'field.report', ['card' => $card['name'], 'signed_by' => $signedBy]);

        return $this->present($r, $v);
    }

    /** The service report as a PDF. */
    public function pdf(Visit $v): string
    {
        $r = Report::query()->where('visit_id', $v->id)->first();
        if (! $r instanceof Report) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This visit has no job card yet.');
        }
        $e = static fn (mixed $x): string => htmlspecialchars((string) $x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $brand = $this->organisations->mailBrand($v->company_id);
        $brief = $this->jobs->brief($v->job_id);
        $jobLine = $brief === null ? '' : trim($brief->reference.' '.$brief->title.($brief->client !== null ? ' · '.$brief->client : ''));
        $tech = $v->technician_id !== null ? ($this->people->names([$v->technician_id])[$v->technician_id] ?? '') : '';
        $t = static fn (?Carbon $c): string => $c?->copy()->setTimezone(Visits::TZ)->format('j M Y, H:i') ?? '—';
        $rows = '';
        foreach ($r->fields as $f) {
            if ($f['type'] === 'photo') {
                continue;
            }
            $a = $r->answers[$f['key']] ?? null;
            $shown = match (true) {
                $a === null, $a === [] => '—',
                is_bool($a) => $a ? 'Yes' : 'No',
                is_array($a) => implode(', ', array_map('strval', $a)),
                default => (string) $a,
            };
            $rows .= '<tr><th>'.$e($f['label']).'</th><td>'.nl2br($e($shown)).'</td></tr>';
        }
        $photos = '';
        foreach ($r->photos as $p) {
            $bytes = $this->disk()->exists($p['path']) ? (string) $this->disk()->get($p['path']) : '';
            $mime = str_ends_with(strtolower($p['path']), '.png') ? 'image/png' : 'image/jpeg';
            if ($bytes !== '' && ! str_ends_with(strtolower($p['path']), '.heic')) {
                $photos .= '<img class="ph" src="data:'.$mime.';base64,'.base64_encode($bytes).'">';
            }
        }
        $sign = $r->signature !== null
            ? '<p><img class="sig" src="data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 120"><path d="'.$e($r->signature).'" fill="none" stroke="#0f172a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>').'"><br>'.$e($r->signed_by ?? '').'</p>'
            : '<p>Not signed.</p>';
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:16mm 14mm}body{font-family:DejaVu Sans,sans-serif;font-size:10pt;color:#1a1a1a}'
            .'header{border-bottom:3px solid '.$e($brand->toView()['color']).';padding-bottom:6px;margin-bottom:12px}.co{font-size:13pt;font-weight:bold}'
            .'h1{font-size:16pt;margin:4px 0}h2{font-size:12pt;margin:16px 0 6px}.sub{color:#555}'
            .'table{border-collapse:collapse;width:100%}th,td{border:1px solid #ddd;padding:5px 6px;text-align:left;vertical-align:top}th{width:35%;background:#f6f7f9;font-weight:normal;color:#444}'
            .'.ph{width:58mm;height:44mm;object-fit:cover;margin:0 3mm 3mm 0}.sig{width:70mm;height:28mm;border-bottom:1px solid #999}</style></head><body>'
            .'<header><span class="co">'.$e($brand->name).'</span></header>'
            .'<h1>'.$e($r->template_name).'</h1>'
            .'<p class="sub">'.$e($jobLine).'</p>'
            .'<table><tr><th>Where</th><td>'.$e($v->address ?? '—').'</td></tr><tr><th>Technician</th><td>'.$e($tech).'</td></tr>'
            .'<tr><th>Arrived</th><td>'.$e($t($v->arrived_at)).'</td></tr><tr><th>Finished</th><td>'.$e($t($v->finished_at ?? $r->submitted_at)).'</td></tr></table>'
            .'<h2>The work</h2><table>'.$rows.'</table>'
            .($photos !== '' ? '<h2>Photos</h2>'.$photos : '')
            .'<h2>Client sign-off</h2>'.$sign
            .'</body></html>';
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

    /** The service report from the client's private link (signed, no account): runs across the workspace's companies. */
    public function sharedPdf(string $visitId): string
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $companies = $this->tenancy->run(new TenantContext($context->groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($context->groupId, $companies), function () use ($visitId): string {
            $v = Visit::query()->find($visitId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This report isn’t there any more.');

            return $this->pdf($v);
        });
    }

    /** A private link to the service report for the client, good for 30 days. */
    public function shareLink(Visit $v): string
    {
        return URL::temporarySignedRoute('api.v1.field.report.shared', now()->addDays(30), ['visit' => $v->id]);
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /** @return array<string, mixed> */
    private function present(Report $r, Visit $v): array
    {
        $by = $this->people->names([$r->submitted_by])[$r->submitted_by] ?? 'Someone';

        return ['id' => $r->id, 'name' => $r->template_name, 'fields' => $r->fields, 'answers' => $r->answers,
            'photos' => array_values(array_map(fn (array $p): array => ['field' => $p['field'],
                'url' => URL::temporarySignedRoute('api.v1.field.photo', now()->addMinutes(30), ['p' => $p['path']])], $r->photos)),
            'signature' => $r->signature !== null ? 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 120"><path d="'.htmlspecialchars($r->signature, ENT_QUOTES).'" fill="none" stroke="#0f172a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>') : null,
            'signed_by' => $r->signed_by, 'by' => $by, 'submitted_at' => $r->submitted_at->toIso8601String(),
            'pdf_path' => "visits/{$v->id}/report.pdf", 'share_url' => $this->shareLink($v)];
    }

    private function store(UploadedFile $file, Visit $v): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'heic', 'webp'], true) || ! str_starts_with((string) $file->getMimeType(), 'image/') || (int) $file->getSize() > 10 * 1024 * 1024) {
            throw self::invalid('photos', 'Add photos (JPG, PNG or HEIC), up to 10 MB each.');
        }
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/%s/field/%s/%s.%s', $context->groupId, $v->company_id, $v->id, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));

        return $path;
    }

    private static function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }
}
