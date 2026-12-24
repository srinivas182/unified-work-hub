<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Privacy;

use App\Modules\Feedback\Models\FeedbackItem;
use App\Modules\Feedback\Models\FeedbackVote;
use App\Support\Privacy\PersonalDataSource;

/** Ideas and problems a person sent us, and their votes (Sprint 31D). */
final class FeedbackPersonalData implements PersonalDataSource
{
    public function label(): string
    {
        return 'Ideas and problems you sent';
    }

    public function export(string $userId): array
    {
        return FeedbackItem::query()->where('created_by', $userId)->oldest()
            ->get(['kind', 'title', 'details', 'status', 'reply', 'created_at'])
            ->map(static fn (FeedbackItem $i): array => [
                'kind' => $i->kind, 'title' => $i->title, 'details' => $i->details, 'status' => $i->status, 'our_reply' => $i->reply, 'when' => $i->created_at?->toIso8601String(),
            ])->values()->all();
    }

    public function erase(string $userId): array
    {
        // The idea stays for everyone who voted on it; the words that could name the person go.
        FeedbackItem::query()->where('created_by', $userId)->update(['details' => null, 'page' => null]);
        FeedbackVote::query()->where('user_id', $userId)->delete();

        return [];
    }
}
