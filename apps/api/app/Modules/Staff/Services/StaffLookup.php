<?php

declare(strict_types=1);

namespace App\Modules\Staff\Services;

use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Contracts\StaffRef;
use App\Modules\Staff\Models\StaffRecord;
use Illuminate\Support\Carbon;

final readonly class StaffLookup implements StaffDirectory
{
    public function find(string $recordId): ?StaffRef
    {
        $r = StaffRecord::query()->find($recordId);

        return $r instanceof StaffRecord ? self::ref($r) : null;
    }

    public function forUser(string $userId, ?string $companyId = null): ?StaffRef
    {
        $q = StaffRecord::query()->where('user_id', $userId)->orderByDesc('start_date');
        if ($companyId !== null) {
            $q->where('company_id', $companyId);
        }
        $r = $q->first();

        return $r instanceof StaffRecord ? self::ref($r) : null;
    }

    public function current(string $companyId): array
    {
        $today = Carbon::today()->toDateString();

        return array_values(StaffRecord::query()->where('company_id', $companyId)
            ->where(fn ($w) => $w->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->orderBy('full_name')->limit(1000)->get()->map(fn (StaffRecord $r): StaffRef => self::ref($r))->all());
    }

    private static function ref(StaffRecord $r): StaffRef
    {
        return new StaffRef($r->id, $r->company_id, $r->user_id, $r->full_name, $r->job_title, $r->manager_id, $r->employment_type,
            $r->start_date->toDateString(), $r->end_date?->toDateString(), $r->department);
    }

    public function departmentsLedBy(string $userId): array
    {
        $mine = StaffRecord::query()->where('user_id', $userId)->pluck('id');
        if ($mine->isEmpty()) {
            return [];
        }

        return array_values(StaffRecord::query()->whereIn('manager_id', $mine)->whereNotNull('department')->distinct()->get(['company_id', 'department'])
            ->map(fn (StaffRecord $r): array => ['company_id' => $r->company_id, 'department' => (string) $r->department])->all());
    }

    public function forPhone(string $phone, ?string $companyId = null): ?StaffRef
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 9) {
            return null;
        }
        $today = Carbon::today()->toDateString();
        $q = StaffRecord::query()->whereNotNull('work_phone')->where(fn ($w) => $w->whereNull('end_date')->orWhere('end_date', '>=', $today));
        if ($companyId !== null) {
            $q->where('company_id', $companyId);
        }
        foreach ($q->limit(2000)->get() as $r) {
            if (substr(preg_replace('/\D+/', '', (string) $r->work_phone) ?? '', -9) === substr($digits, -9)) {
                return self::ref($r);
            }
        }

        return null;
    }
}
