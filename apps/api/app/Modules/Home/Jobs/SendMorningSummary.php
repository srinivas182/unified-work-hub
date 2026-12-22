<?php

declare(strict_types=1);

namespace App\Modules\Home\Jobs;

use App\Modules\Home\Models\Preference;
use App\Modules\Home\Notifications\MorningSummaryMail;
use App\Modules\Home\Services\MorningSummary;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One person's morning summary, built with exactly their own access. */
final class SendMorningSummary implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $groupId, public readonly string $userId) {}

    public function handle(TenantContextManager $tenancy, Organisations $organisations, AuthFactory $auth, MorningSummary $summary, People $people, WhatsAppActions $whatsapp): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies, $this->userId), function () use ($auth, $summary, $people, $whatsapp, $organisations): void {
            $preference = Preference::query()->find($this->userId);
            $auth->forgetGuards();
            $auth->shouldUse('web');
            if ($preference === null || ! $preference->morning_summary || ! $auth->guard('web')->onceUsingId($this->userId)) {
                return;
            }
            try {
                $name = $people->names([$this->userId])[$this->userId] ?? '';
                $lines = $summary->lines(explode(' ', trim($name))[0] ?: 'there');
                $url = 'https://'.($organisations->currentGroup()->primaryHost ?? '').'/';
                $phone = $people->verifiedPhones([$this->userId])[$this->userId] ?? null;
                $sent = $preference->channel === 'whatsapp' && $phone !== null
                    && $whatsapp->message(null, $phone, implode("\n", $lines)."\n\n".$url, 'uwh_morning_summary', [implode(' · ', $lines)]);
                if (! $sent) {
                    $people->notify([$this->userId], (new MorningSummaryMail($lines, $url))->withBrand($organisations->mailBrand(null)));
                }
            } finally {
                $auth->forgetGuards();
            }
        });
    }
}
