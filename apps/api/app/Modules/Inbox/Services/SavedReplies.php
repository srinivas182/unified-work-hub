<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Inbox\Models\SavedReply;
use App\Modules\Inbox\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;

/**
 * Saved replies (Sprint 20E). Anyone who may reply in a company can use that
 * company's replies and the group's; people who manage mailboxes keep them.
 * Placeholders: {first_name}, {name}, {my_name}, {company}.
 */
final readonly class SavedReplies
{
    public const MAX = 200;

    public const PLACEHOLDERS = ['{first_name}', '{name}', '{my_name}', '{company}'];

    public function __construct(private InboxAccess $inbox, private Access $access) {}

    /** @return Collection<int, SavedReply> */
    public function usable(): Collection
    {
        $companies = $this->access->companiesWhere(Permissions::REPLY);
        if ($companies === [] && ! $this->access->allowsGroupWide(Permissions::REPLY)) {
            return new Collection;
        }

        return SavedReply::query()
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies))
            ->orderByDesc('times_used')->orderBy('title')->limit(self::MAX)->get();
    }

    /** @param array{company_id: string|null, shortcut: string, title: string, body: string} $data */
    public function create(array $data): SavedReply
    {
        $this->assertManage($data['company_id']);
        if (SavedReply::query()->count() >= self::MAX) {
            throw new ProblemException(422, 'too-many', 'Too many saved replies', 'Remove some you no longer use first.');
        }

        return SavedReply::query()->create($data + ['created_by' => $this->inbox->userId()]);
    }

    /** @param array<string, string> $data shortcut, title and/or body */
    public function update(string $id, array $data): SavedReply
    {
        $reply = $this->find($id);
        $this->assertManage($reply->company_id);
        $reply->fill($data)->save();

        return $reply;
    }

    public function delete(string $id): void
    {
        $reply = $this->find($id);
        $this->assertManage($reply->company_id);
        $reply->delete();
    }

    public function used(string $id): void
    {
        $reply = $this->find($id);
        $reply->increment('times_used');
    }

    private function find(string $id): SavedReply
    {
        return SavedReply::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That saved reply isn’t in a company you can see.');
    }

    private function assertManage(?string $companyId): void
    {
        $this->inbox->assert(Permissions::MANAGE, $companyId, $companyId === null
            ? 'Only people who manage mailboxes for the whole group can keep group-wide saved replies.'
            : 'You don’t have permission to keep saved replies for this company.');
    }
}
