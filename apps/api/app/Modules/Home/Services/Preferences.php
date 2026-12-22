<?php

declare(strict_types=1);

namespace App\Modules\Home\Services;

use App\Modules\Home\Models\Preference;
use App\Modules\Home\Models\SummaryRoute;
use App\Modules\Identity\Contracts\People;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\DB;

/** Your morning summary choice. WhatsApp needs a confirmed cell number; otherwise it comes by email. */
final readonly class Preferences
{
    public function __construct(private AuthFactory $auth, private People $people) {}

    /** @return array{morning_summary: bool, channel: string, hour: int, whatsapp_ready: bool} */
    public function get(): array
    {
        $me = (string) $this->auth->guard()->id();
        $p = Preference::query()->find($me);

        return [
            'morning_summary' => $p !== null && $p->morning_summary,
            'channel' => $p->channel ?? 'whatsapp',
            'hour' => $p->hour ?? 7,
            'whatsapp_ready' => isset($this->people->verifiedPhones([$me])[$me]),
        ];
    }

    /** @return array{morning_summary: bool, channel: string, hour: int, whatsapp_ready: bool} */
    public function save(bool $on, string $channel, int $hour): array
    {
        $me = (string) $this->auth->guard()->id();
        DB::transaction(function () use ($me, $on, $channel, $hour): void {
            $p = Preference::query()->updateOrCreate(['user_id' => $me], ['morning_summary' => $on, 'channel' => $channel, 'hour' => $hour]);
            if ($on) {
                SummaryRoute::query()->updateOrCreate(['user_id' => $me], ['group_id' => $p->group_id, 'hour' => $hour]);
            } else {
                SummaryRoute::query()->whereKey($me)->delete();
            }
        });

        return $this->get();
    }
}
