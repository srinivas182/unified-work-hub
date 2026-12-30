<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees which inboxes (ADR-0023), on top of row-level security:
 * a company's inbox needs the permission in that company; the group's inbox
 * (company null) needs it group-wide. Guests never see inboxes.
 */
final readonly class InboxAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    /** The signed-in person, or null when the system acts (e.g. a job update sent automatically). */
    public function userIdOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }

    public function can(string $permission, ?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide($permission);
        }

        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    public function assert(string $permission, ?string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    /** True when the person can work the inbox of at least one company (not as a guest). */
    public function viewsAnyCompany(): bool
    {
        foreach ($this->access->companiesWhere(Permissions::VIEW) as $c) {
            if (! $this->access->isGuestIn($c)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Limits a query on a company-scoped inbox table to what the person may see.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function visible(Builder $query, string $permission = Permissions::VIEW): Builder
    {
        $companies = array_values(array_filter(
            $this->access->companiesWhere($permission),
            fn (string $c): bool => ! $this->access->isGuestIn($c),
        ));
        $groupWide = $this->access->allowsGroupWide($permission);

        return $query->where(function (Builder $q) use ($companies, $groupWide): void {
            $q->whereIn('company_id', $companies);
            if ($groupWide) {
                $q->orWhereNull('company_id');
            }
        });
    }

    public function conversation(string $id): Conversation
    {
        $conversation = $this->visible(Conversation::query())->with('mailbox')->find($id);

        return $conversation ?? throw new ProblemException(404, 'not-found', 'Not found', 'This email doesn’t exist or you can’t see it.');
    }

    public function mailbox(string $id, string $permission = Permissions::MANAGE): Mailbox
    {
        $mailbox = $this->visible(Mailbox::query(), $permission)->find($id);

        return $mailbox ?? throw new ProblemException(404, 'not-found', 'Not found', 'This mailbox doesn’t exist or you can’t manage it.');
    }
}
