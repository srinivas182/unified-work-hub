<?php

declare(strict_types=1);

namespace App\Modules\Setup\Listeners;

use App\Modules\Identity\Events\WorkspaceSignedUp;
use App\Modules\Setup\Models\NudgeDue;
use App\Modules\Setup\Models\Onboarding;
use App\Modules\Setup\Services\GettingStarted;
use Illuminate\Support\Carbon;

/** Keeps the sign-up description (to build the hub) and plans the first tip for tomorrow. */
final class StartGettingStarted
{
    public function handle(WorkspaceSignedUp $event): void
    {
        Onboarding::create([
            'description' => $event->description,
            'phone' => $event->phone,
            'method' => $event->method,
            'signed_up_at' => now(),
            'nudges' => [],
        ]);
        NudgeDue::query()->updateOrCreate(['group_id' => $event->groupId],
            ['remind_on' => Carbon::now(GettingStarted::TZ)->addDay()->toDateString()]);
    }
}
