<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobComment;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Notifications\MentionedOnJob;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Comments and internal notes. Mentions are written "@[Name](user-id)";
 * only people who can see the comment are notified, and they start
 * watching the job.
 */
final readonly class CommentService
{
    private const MENTION = '/@\[([^\]\n]{1,120})\]\(([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\)/i';

    /** People may fix their own comment for a short while. */
    public const EDIT_MINUTES = 15;

    public function __construct(
        private JobAccess $access,
        private JobHistory $history,
        private People $people,
        private JobLinks $links,
        private JobSharing $sharing,
        private Organisations $organisations,
    ) {}

    public function add(Job $job, string $body, bool $internal, ?string $clientRef = null): JobComment
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::COMMENT_CREATE, $job->company_id, 'You can’t comment on this job.');
        if ($internal && ! $this->access->seesInternal($job->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t write internal notes.');
        }
        $body = self::clean($body);
        $me = $this->access->userId();
        if ($clientRef !== null) {
            $existing = JobComment::query()->where('job_id', $job->id)->where('client_ref', $clientRef)->where('author_id', $me)->first();
            if ($existing !== null) {
                return $existing; // sent again by an offline phone: already here
            }
        }
        $names = $this->people->names([$me]);

        [$comment, $mentioned] = DB::transaction(function () use ($job, $body, $internal, $me, $names, $clientRef): array {
            $comment = JobComment::create([
                'company_id' => $job->company_id,
                'job_id' => $job->id,
                'author_id' => $me,
                'author_name' => $names[$me] ?? null,
                'body' => $body,
                'visibility' => $internal ? 'internal' : 'everyone',
                'client_ref' => $clientRef,
            ]);
            $mentioned = $this->mentionable($job, self::mentions($body), $internal);
            foreach ([$me, ...$mentioned] as $watcher) {
                JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $watcher], ['company_id' => $job->company_id]);
            }
            $this->history->add($job, 'comment', ['comment_id' => $comment->id], $comment->visibility);

            return [$comment, $mentioned];
        });

        $others = array_values(array_diff($mentioned, [$me]));
        if ($others !== []) {
            $this->people->notify($others, (new MentionedOnJob($job->reference, $job->title, $names[$me] ?? 'Someone',
                mb_strimwidth(self::plain($body), 0, 200, '…'), $this->links->job($job->company_id, $job->id)))
                ->withBrand($this->organisations->mailBrand($job->company_id)));
        }

        return $comment;
    }

    public function edit(JobComment $comment, string $body): JobComment
    {
        $this->assertOwn($comment);
        if ($comment->created_at === null || $comment->created_at->lt(now()->subMinutes(self::EDIT_MINUTES))) {
            throw new ProblemException(409, 'too-late', 'Too late to change', 'Comments can be changed for '.self::EDIT_MINUTES.' minutes. Add a new one instead.');
        }
        $comment->forceFill(['body' => self::clean($body), 'edited_at' => now()])->save();

        return $comment;
    }

    public function delete(JobComment $comment): void
    {
        $this->assertOwn($comment);
        // Kept as a placeholder so the conversation still makes sense.
        $comment->forceFill(['body' => '', 'deleted_at' => now()])->save();
    }

    /** @return list<string> user ids mentioned in a body */
    public static function mentions(string $body): array
    {
        preg_match_all(self::MENTION, $body, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[2])));
    }

    /** Mentions shown as plain names, for emails and previews. */
    public static function plain(string $body): string
    {
        return (string) preg_replace(self::MENTION, '@$1', $body);
    }

    private static function clean(string $body): string
    {
        $body = trim(strip_tags($body));
        if ($body === '' || mb_strlen($body) > 10000) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Write between 1 and 10,000 characters.',
                ['errors' => ['body' => ['Write between 1 and 10,000 characters.']]]);
        }

        return $body;
    }

    /**
     * Mentioned people who will be able to see the comment: people who work in
     * the company, or (for comments everyone sees) guests the job is shared with.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function mentionable(Job $job, array $ids, bool $internal): array
    {
        $guests = $internal ? [] : array_column($this->sharing->guests($job), 'id');

        return array_values(array_filter($ids, fn (string $id): bool => $this->people->isAssignable($id, $job->company_id) || in_array($id, $guests, true)));
    }

    private function assertOwn(JobComment $comment): void
    {
        if ($comment->author_id !== $this->access->userId() || $comment->deleted_at !== null) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can only change your own comments.');
        }
    }
}
