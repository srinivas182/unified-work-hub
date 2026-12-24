<?php

declare(strict_types=1);

namespace App\Modules\Setup\Listeners;

use App\Modules\Identity\Events\DemoKept;
use App\Modules\Setup\Models\NudgeDue;
use App\Modules\Setup\Models\Onboarding;
use App\Modules\Setup\Services\GettingStarted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A demo hub is kept: it's never paused, and the getting-started tips begin (Sprint 30A). */
final class KeepDemoHub
{
    public function handle(DemoKept $event): void
    {
        DB::table('setup_demo_due')->where('group_id', $event->groupId)->delete();
        Onboarding::query()->first()?->forceFill(['method' => 'demo-kept'])->save();
        NudgeDue::query()->updateOrCreate(['group_id' => $event->groupId], ['remind_on' => Carbon::now(GettingStarted::TZ)->addDay()->toDateString()]);
    }
}
