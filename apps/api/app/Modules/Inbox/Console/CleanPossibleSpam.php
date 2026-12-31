<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Console;

use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Services\InboxContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes Possible spam nobody brought back (Sprint 57H, ADR-0164): conversations still marked
 * spam whose last email is older than `uwh.inbox.spam_keep_days`, with their emails and files.
 * Conversations turned into a job or a lead are kept. Runs daily, one workspace at a time.
 */
final class CleanPossibleSpam extends Command
{
    protected $signature = 'inbox:clean-spam';

    protected $description = 'Delete Possible spam older than the keep time';

    public function handle(TenantContextManager $tenancy, InboxContext $contexts): int
    {
        $days = max(1, (int) config('uwh.inbox.spam_keep_days'));
        $before = now()->subDays($days);
        $disk = Storage::disk((string) config('uwh.inbox.attachments_disk'));
        $total = 0;
        $groups = InboxRoute::query()->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            $total += $tenancy->run($contexts->for((string) $groupId, null), function () use ($before, $disk): int {
                $count = 0;
                Conversation::query()->where('status', 'spam')->whereNull('job_id')->whereNull('deal_id')
                    ->where(fn ($q) => $q->where('last_message_at', '<', $before)->orWhere(fn ($w) => $w->whereNull('last_message_at')->where('created_at', '<', $before)))
                    ->select('id')->chunkById(200, function ($chunk) use ($disk, &$count): void {
                        $ids = $chunk->pluck('id')->all();
                        $paths = Attachment::query()->whereIn('message_id', fn ($q) => $q->select('id')->from('inbox_messages')->whereIn('conversation_id', $ids))
                            ->where('path', '!=', '')->pluck('path')->all();
                        DB::transaction(fn () => Conversation::query()->whereIn('id', $ids)->delete()); // emails and files' rows go with it
                        if ($paths !== []) {
                            $disk->delete($paths);
                        }
                        $count += count($ids);
                    });

                return $count;
            });
        }
        Log::info('inbox.spam.cleaned', ['conversations' => $total, 'days' => $days]);
        $this->info("Deleted {$total} Possible spam conversations older than {$days} days.");

        return self::SUCCESS;
    }
}
