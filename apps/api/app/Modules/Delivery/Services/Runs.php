<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Delivery\Models\Stop;
use App\Modules\Delivery\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The driver's day (Sprint 28B, ADR-0071): my stops in order, "I'm here", and
 * proof at each stop (photo, the receiver's signature, the one-time code).
 * Proof sent from a phone without signal carries the phone's own id, so a
 * resend counts once. When a load's last stop is done, the job is done.
 */
final readonly class Runs
{
    public function __construct(private DeliveryAccess $delivery, private Stops $stops, private Jobs $jobs, private Access $access, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function mine(?string $date): array
    {
        $day = Stops::day($date);
        $companies = $this->access->companiesWhere(Permissions::DRIVE);
        $rows = Stop::query()->whereIn('company_id', $companies)->where('driver_id', $this->delivery->me())->where('run_date', $day)->orderBy('sequence')->get()->all();
        $rules = [];
        foreach (array_unique(array_map(fn (Stop $s): string => $s->company_id, $rows)) as $c) {
            $rules[$c] = $this->delivery->proofRules($c);
        }

        return ['date' => $day, 'rules' => $rules, 'stops' => array_values(array_map(fn (array $s): array => $s + ['company_id' => $this->companyOf($rows, $s['id'])],
            $this->stops->present($rows, false)))];
    }

    /** @return array<string, mixed> */
    public function arrive(string $id): array
    {
        $s = $this->mineOnly($id);
        if ($s->status === 'pending') {
            $s->forceFill(['status' => 'arrived', 'arrived_at' => Carbon::now()])->save();
        }

        return $this->stops->present([$s], false)[0];
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    public function complete(string $id, ?string $clientRef, array $photos, ?string $signature, ?string $signedBy, ?string $code, ?string $note, ?float $lat, ?float $lng): array
    {
        if ($clientRef !== null) {
            $again = Stop::query()->where('client_ref', $clientRef)->first();
            if ($again instanceof Stop) {
                return $this->stops->present([$again], false)[0];
            }
        }
        $s = $this->mineOnly($id);
        if ($s->status === 'done') {
            throw new ProblemException(409, 'done', 'Already done', 'This stop is already done.');
        }
        $rules = $this->delivery->proofRules($s->company_id);
        if ($rules['photo'] && $photos === []) {
            throw DeliveryAccess::invalid('photos', $s->kind === 'deliver' ? 'Take a photo of the goods where you left them.' : 'Take a photo of the load.');
        }
        $signature = $signature !== null && trim($signature) !== '' ? trim($signature) : null;
        if ($signature !== null && (strlen($signature) > 20000 || preg_match('/^[ML0-9 .,-]+$/', $signature) !== 1)) {
            throw DeliveryAccess::invalid('signature', 'The signature didn’t come through. Ask them to sign again.');
        }
        $signedBy = $signedBy !== null && trim($signedBy) !== '' ? mb_substr(trim($signedBy), 0, 120) : null;
        if ($s->kind === 'deliver' && $rules['signature'] && ($signature === null || $signedBy === null)) {
            throw DeliveryAccess::invalid('signature', 'Ask the receiver to sign and type their name.');
        }
        $codeOk = null;
        if ($s->kind === 'deliver' && $s->code !== null && ($rules['code'] || ($code !== null && $code !== ''))) {
            $codeOk = $code !== null && hash_equals($s->code, trim($code));
            if (! $codeOk) {
                throw DeliveryAccess::invalid('code', 'That code doesn’t match. Ask the receiver for the 4-digit code on their tracking message.');
            }
        }
        $paths = array_map(fn (UploadedFile $f): string => $this->delivery->storePhoto($f, $s->company_id, $s->id), array_slice($photos, 0, 6));
        DB::transaction(function () use ($s, $clientRef, $paths, $signature, $signedBy, $codeOk, $note, $lat, $lng): void {
            $s->forceFill(['status' => 'done', 'client_ref' => $clientRef !== null && Str::isUuid($clientRef) ? $clientRef : null, 'photos' => array_values($paths),
                'signature' => $signature, 'signed_by' => $signedBy, 'code_ok' => $codeOk, 'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                'lat' => $lat !== null && abs($lat) <= 90 ? round($lat, 6) : null, 'lng' => $lng !== null && abs($lng) <= 180 ? round($lng, 6) : null,
                'arrived_at' => $s->arrived_at ?? Carbon::now(), 'done_at' => Carbon::now(), 'done_by' => $this->delivery->me(), 'failed_reason' => null])->save();
        });
        $this->jobs->note($s->job_id, $s->kind === 'collect' ? 'delivery.collected' : 'delivery.delivered', ['address' => $s->address, 'signed_by' => $signedBy], false);
        $this->audit->record('delivery.stop.done', 'job', $s->job_id, $s->company_id, ['after' => ['kind' => $s->kind, 'photos' => count($paths), 'signed' => $signature !== null, 'code_ok' => $codeOk]]);
        if (! Stop::query()->where('job_id', $s->job_id)->where('status', '!=', 'done')->exists()) {
            try {
                $this->jobs->setStatus($s->job_id, 'done', true);
            } catch (ProblemException) {
                // A job type without "done": the dispatcher closes it by hand.
            }
        }

        return $this->stops->present([$s], false)[0];
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @return array<string, mixed>
     */
    public function fail(string $id, string $reason, array $photos): array
    {
        $s = $this->mineOnly($id);
        if ($s->status === 'done') {
            throw new ProblemException(409, 'done', 'Already done', 'This stop is already done.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw DeliveryAccess::invalid('reason', 'Say what happened, e.g. nobody home, gate locked.');
        }
        $paths = array_map(fn (UploadedFile $f): string => $this->delivery->storePhoto($f, $s->company_id, $s->id), array_slice($photos, 0, 3));
        $s->forceFill(['status' => 'failed', 'failed_reason' => mb_substr($reason, 0, 300), 'photos' => array_values($paths), 'done_at' => Carbon::now(), 'done_by' => $this->delivery->me()])->save();
        $this->jobs->note($s->job_id, 'delivery.failed', ['address' => $s->address, 'reason' => $s->failed_reason], false);
        $this->audit->record('delivery.stop.failed', 'job', $s->job_id, $s->company_id, ['after' => ['reason' => $s->failed_reason]]);

        return $this->stops->present([$s], false)[0];
    }

    private function mineOnly(string $id): Stop
    {
        $s = $this->delivery->stop($id);
        if ($s->driver_id !== $this->delivery->me() || ! $this->delivery->can(Permissions::DRIVE, $s->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not your stop', 'This stop is on someone else’s run.');
        }

        return $s;
    }

    /** @param array<int, Stop> $rows */
    private function companyOf(array $rows, string $id): ?string
    {
        foreach ($rows as $r) {
            if ($r->id === $id) {
                return $r->company_id;
            }
        }

        return null;
    }
}
