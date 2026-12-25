<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Feedback\Jobs\SendFeedbackToHq;
use App\Modules\Feedback\Models\FeedbackItem;
use App\Modules\Feedback\Models\FeedbackVote;
use App\Modules\Feedback\Notifications\IdeaAnswered;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Text\Similar;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ideas and issues from anyone in the group (ADR-0033). Ideas are open to
 * the whole group, who vote; issues are seen by whoever reported them and
 * group admins. Each one goes to HQ for triage, without the person's name.
 */
final readonly class Feedback
{
    public const MANAGE = 'feedback.board.manage';

    public function __construct(private AuthFactory $auth, private Access $access, private People $people, private AuditTrail $audit, private Organisations $organisations) {}

    /** @return Collection<int, FeedbackItem> */
    public function list(string $kind): Collection
    {
        $query = FeedbackItem::query()->where('kind', $kind);
        if ($kind === 'issue' && ! $this->access->allowsGroupWide(self::MANAGE)) {
            $query->where('created_by', $this->me());
        }

        return $query->orderByRaw("case when status in ('done', 'declined') then 1 else 0 end")->orderByDesc('votes')->orderByDesc('created_at')->limit(100)->get();
    }

    /**
     * Ideas or issues like this title, here and among what HQ has published,
     * best first (Sprint 30C: so the same idea is voted for, not asked twice).
     *
     * @return list<array{id: string, title: string, status: string, votes: int, source: 'here'|'everyone', score: float}>
     */
    public function similar(string $kind, string $title): array
    {
        $out = [];
        $query = FeedbackItem::query()->where('kind', $kind)->whereNotIn('status', ['declined']);
        if ($kind === 'issue' && ! $this->access->allowsGroupWide(self::MANAGE)) {
            $query->where('created_by', $this->me());
        }
        foreach ($query->limit(500)->get(['id', 'title', 'status', 'votes']) as $i) {
            $score = Similar::score($title, $i->title);
            if ($score >= Similar::THRESHOLD) {
                $out[] = ['id' => $i->id, 'title' => $i->title, 'status' => $i->status, 'votes' => $i->votes, 'source' => 'here', 'score' => round($score, 2)];
            }
        }
        usort($out, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($out, 0, 5);
    }

    public function submit(string $kind, string $title, ?string $details, ?string $page, bool $different = false, bool $creditMe = false): FeedbackItem
    {
        $alike = $this->similar($kind, $title);
        if ($alike !== [] && ! $different) {
            throw new ProblemException(409, 'similar', 'Someone asked for this already', 'Vote for the one that’s already here, or say yours is different.', ['similar' => $alike]);
        }
        $item = FeedbackItem::query()->create([
            'kind' => $kind,
            'title' => trim(strip_tags($title)),
            'details' => $details !== null ? trim(strip_tags($details)) : null,
            'page' => $page !== null ? mb_substr(strip_tags($page), 0, 200) : null,
            'created_by' => $this->me(),
            'votes' => $kind === 'idea' ? 1 : 0,
            // Sprint 46B: named in What's new only if they chose it: first name and company, nothing else.
            'credit_name' => $creditMe ? $this->creditName() : null,
        ]);
        if ($kind === 'idea') {
            FeedbackVote::query()->create(['item_id' => $item->id, 'user_id' => $this->me()]);
        }
        SendFeedbackToHq::dispatch($item->group_id, $item->id)->afterCommit();

        return $item;
    }

    /** Votes for an idea, or takes the vote back. */
    public function vote(FeedbackItem $item): FeedbackItem
    {
        if ($item->kind !== 'idea') {
            throw new ProblemException(422, 'not-an-idea', 'Only ideas get votes', 'You can vote for ideas, not issues.');
        }
        DB::transaction(function () use ($item): void {
            $mine = FeedbackVote::query()->where('item_id', $item->id)->where('user_id', $this->me());
            $mine->exists() ? $mine->delete() : FeedbackVote::query()->create(['item_id' => $item->id, 'user_id' => $this->me()]);
            $item->forceFill(['votes' => FeedbackVote::query()->where('item_id', $item->id)->count()])->save();
        });
        SendFeedbackToHq::dispatch($item->group_id, $item->id)->afterCommit();

        return $item->refresh();
    }

    /** A group admin (or HQ, through the control plane) sets the status and replies. */
    public function answer(FeedbackItem $item, string $status, ?string $reply, bool $fromHq = false, ?int $reward = null): FeedbackItem
    {
        if (! $fromHq && ! $this->access->allowsGroupWide(self::MANAGE)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only group admins can answer ideas and issues.');
        }
        $changed = $item->status !== $status;
        $rewarded = $fromHq && $reward !== null && $reward > 0 && $item->reward_minor === null;
        $item->forceFill(['status' => $status, 'reply' => $reply !== null ? trim(strip_tags($reply)) : $item->reply]
            + ($rewarded ? ['reward_minor' => $reward] : []))->save();
        $this->audit->record('feedback.item.answered', 'feedback', $item->id, null, ['after' => ['status' => $status, 'by' => $fromHq ? 'hq' : 'group']]);
        if (($changed && $status !== 'new') || $rewarded) {
            // Everyone who asked or voted hears how it ended (Sprint 30C).
            $people = array_values(array_unique([$item->created_by, ...FeedbackVote::query()->where('item_id', $item->id)->pluck('user_id')->map(strval(...))->all()]));
            $host = $this->organisations->currentGroup()->primaryHost ?? '';
            $this->people->notify($people, new IdeaAnswered($item->title, $status, $item->reply, 'https://'.$host.'/ideas', $rewarded ? $reward : null));
        }

        return $item;
    }

    public function canManage(): bool
    {
        return $this->access->allowsGroupWide(self::MANAGE);
    }

    public function find(string $id): FeedbackItem
    {
        $item = FeedbackItem::query()->find($id);
        $visible = $item !== null && ($item->kind === 'idea' || $item->created_by === $this->me() || $this->access->allowsGroupWide(self::MANAGE));

        return $visible ? $item : throw new ProblemException(404, 'not-found', 'Not found', 'This idea or issue doesn’t exist.');
    }

    /**
     * @param  Collection<int, FeedbackItem>  $items
     * @return list<string> ids of the items you voted for
     */
    public function myVotes(Collection $items): array
    {
        return array_values(FeedbackVote::query()->whereIn('item_id', $items->pluck('id'))->where('user_id', $this->me())->pluck('item_id')->map(strval(...))->all());
    }

    /**
     * @param  Collection<int, FeedbackItem>  $items
     * @return array<string, string>
     */
    public function names(Collection $items): array
    {
        return $this->people->names(array_values(array_unique($items->pluck('created_by')->map(strval(...))->all())));
    }

    /** "Thandi at Ekasi iT Solutions": the first name and the workspace's name. */
    private function creditName(): string
    {
        $user = $this->auth->guard()->user();
        $name = $user !== null ? (string) $user->getAttribute('name') : '';
        $first = trim(explode(' ', trim($name))[0] ?? '') ?: 'Someone';
        $group = $this->organisations->currentGroup()->name ?? null;

        return mb_substr($group !== null ? "{$first} at {$group}" : $first, 0, 120);
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }
}
