<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Delivery\Models\Stop;
use App\Modules\Delivery\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The receiver's tracking link (Sprint 28B-2, ADR-0072): sent on WhatsApp with
 * their one-time code; the page shows when to expect the driver (stops ahead
 * and an estimate from the driver's pace today), then the proof once delivered.
 * No account; the 48-character link is the key and is stored hashed.
 */
final readonly class Tracking
{
    private const PACE_MINUTES = 30;

    public function __construct(private DeliveryAccess $delivery, private Jobs $jobs, private Organisations $organisations, private TenantContextManager $tenancy, private AuditTrail $audit) {}

    /** @return array{url: string, message: string, whatsapp: string} */
    public function link(string $stopId): array
    {
        $s = $this->delivery->stop($stopId);
        $this->delivery->assert(Permissions::DISPATCH, $s->company_id, 'Only dispatchers send tracking links.');
        if ($s->kind !== 'deliver') {
            throw new ProblemException(422, 'not-delivery', 'Only deliveries', 'Tracking links are for the people receiving a delivery.');
        }
        $token = Str::random(48);
        $s->forceFill(['track_token_hash' => hash('sha256', $token), 'tracking_sent_at' => Carbon::now()])->save();
        $this->audit->record('delivery.tracking.sent', 'job', $s->job_id, $s->company_id);
        $host = $this->organisations->companyHost($s->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/t/'.$token;
        $brand = $this->organisations->mailBrand($s->company_id)->name;
        $when = $s->run_date->format('D j M').(($w = $this->window($s)) !== null ? ", {$w}" : '');
        $message = "{$brand}: your delivery is planned for {$when}. Track it here: {$url}".($s->code !== null ? " Your code for the driver: {$s->code}." : '');
        $digits = preg_replace('/\D+/', '', (string) $s->contact_phone) ?? '';

        return ['url' => $url, 'message' => $message, 'whatsapp' => 'https://wa.me/'.$digits.'?text='.rawurlencode($message)];
    }

    /** @return array<string, mixed> */
    public function page(string $token): array
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $companies = $this->tenancy->run(new TenantContext($context->groupId), fn (): array => $this->organisations->companyIds());

        return $this->tenancy->run(new TenantContext($context->groupId, $companies), function () use ($token): array {
            $s = strlen($token) === 48 ? Stop::query()->where('track_token_hash', hash('sha256', $token))->first() : null;
            if (! $s instanceof Stop) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This tracking link isn’t valid any more.');
            }
            $brand = $this->organisations->mailBrand($s->company_id)->toView();
            $job = $this->jobs->findForPlatform([$s->job_id])[$s->job_id] ?? null;
            $driver = $s->driver_id !== null ? ($this->delivery->names([$s->driver_id])[$s->driver_id] ?? null) : null;
            $out = ['company' => ['name' => $brand['name'], 'color' => $brand['color'] ?? null], 'what' => $job?->title, 'reference' => $job?->reference,
                'address' => $s->address, 'date' => $s->run_date->toDateString(), 'window' => $this->window($s), 'status' => $s->status,
                'driver' => $driver !== null ? explode(' ', trim($driver))[0] : null, 'code' => $s->status === 'done' ? null : $s->code,
                'ahead' => null, 'eta' => null, 'delivered' => null, 'failed_reason' => $s->status === 'failed' ? $s->failed_reason : null];
            if ($s->status === 'done') {
                $out['delivered'] = ['at' => $s->done_at?->toIso8601String(), 'signed_by' => $s->signed_by,
                    'photo' => $s->photos !== [] ? $this->delivery->photoUrl($s->photos[0]) : null];
            } elseif ($s->status !== 'failed' && $s->driver_id !== null) {
                $run = Stop::query()->where('company_id', $s->company_id)->where('driver_id', $s->driver_id)->where('run_date', $s->run_date)->orderBy('sequence')->get();
                $ahead = $run->filter(fn (Stop $x): bool => $x->sequence < $s->sequence && in_array($x->status, ['pending', 'arrived'], true))->count();
                $done = $run->filter(fn (Stop $x): bool => $x->done_at !== null)->sortBy('done_at')->values();
                $out['ahead'] = $ahead;
                // An estimate once the run has started: the driver's pace today, else 30 minutes a stop.
                if ($done->isNotEmpty() && $s->run_date->isSameDay(Carbon::now(Stops::TZ))) {
                    $first = $done->first()->done_at;
                    $last = $done->last()->done_at;
                    $pace = $done->count() > 1 && $first !== null && $last !== null
                        ? max(10, min(90, (int) round($first->diffInMinutes($last) / ($done->count() - 1)))) : self::PACE_MINUTES;
                    $out['eta'] = Carbon::now()->addMinutes(($ahead + 1) * $pace)->toIso8601String();
                }
            }

            return $out;
        });
    }

    private function window(Stop $s): ?string
    {
        $t = fn (Carbon $c): string => $c->copy()->setTimezone(Stops::TZ)->format('H:i');
        if ($s->window_from !== null && $s->window_to !== null) {
            return $t($s->window_from).'–'.$t($s->window_to);
        }

        return $s->window_from !== null ? 'from '.$t($s->window_from) : ($s->window_to !== null ? 'by '.$t($s->window_to) : null);
    }
}
