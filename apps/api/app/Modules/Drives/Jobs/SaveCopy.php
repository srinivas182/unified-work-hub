<?php

declare(strict_types=1);

namespace App\Modules\Drives\Jobs;

use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Drives\Clouds\Clouds;
use App\Modules\Drives\Models\CopySetting;
use App\Modules\Drives\Models\DriveConnection;
use App\Modules\Drives\Models\DriveCopy;
use App\Support\OAuth\AccessRefused;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Saves one invoice PDF into the company's Drive folder, with the connection
 * of the person who chose the folder (Sprint 45C). Retries for about a day.
 */
final class SaveCopy implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 6;

    public function __construct(public string $groupId, public string $companyId, public string $copyId) {}

    /** @return list<int> seconds between tries */
    public function backoff(): array
    {
        return [60, 600, 3600, 10800, 43200];
    }

    public function handle(Clouds $clouds, SalesDocuments $documents, TenantContextManager $tenancy): void
    {
        $setting = $tenancy->run(new TenantContext($this->groupId, [$this->companyId]), fn (): ?CopySetting => CopySetting::query()->where('company_id', $this->companyId)->first());
        $result = $tenancy->run(new TenantContext($this->groupId, [$this->companyId], $setting?->user_id), function () use ($clouds, $documents, $setting): ?string {
            $copy = DriveCopy::query()->find($this->copyId);
            if (! $copy instanceof DriveCopy || $copy->status === 'saved') {
                return null;
            }
            $fail = function (string $why, bool $final) use ($copy): string {
                $copy->forceFill(['status' => $final || $this->attempts() >= $this->tries ? 'failed' : 'pending', 'last_error' => $why, 'attempts' => $copy->attempts + 1])->save();

                return $final ? 'final' : 'retry';
            };
            if ($setting === null) {
                return $fail('Saving to Drive was switched off.', true);
            }
            $connection = DriveConnection::query()->where('user_id', $setting->user_id)->first();
            if (! $connection instanceof DriveConnection || $connection->status !== 'active' || $connection->provider !== $setting->provider) {
                return $fail('The Drive that saves invoices isn’t connected. Its owner should connect it again.', true);
            }
            $pdf = $documents->issuedPdf($copy->invoice_id);
            if ($pdf === null) {
                return $fail('The invoice isn’t issued any more.', true);
            }
            try {
                $url = $clouds->get($connection->provider)->upload($connection, $setting->folder_id, $setting->month_folders ? Carbon::now('Africa/Johannesburg')->format('Y-m') : null,
                    $pdf['name'], $pdf['bytes'], 'application/pdf');
            } catch (AccessRefused) {
                $connection->forceFill(['status' => 'needs_reconnect', 'last_error' => 'Drive stopped accepting our access.'])->save();

                return $fail('The Drive stopped accepting our access. Its owner should connect it again.', true);
            } catch (\Throwable $e) {
                report($e);

                return $fail('Drive didn’t answer. We’ll try again.', false);
            }
            $copy->forceFill(['status' => 'saved', 'web_url' => mb_substr($url, 0, 1000), 'name' => mb_substr($pdf['name'], 0, 250), 'last_error' => null, 'attempts' => $copy->attempts + 1])->save();

            return null;
        });
        if ($result === 'retry' && $this->attempts() < $this->tries) {
            $this->release($this->backoff()[min($this->attempts() - 1, 4)]);
        }
    }
}
