<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Calendar\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees which calendar entries: your own (organiser or invited) always;
 * colleagues' entries in companies where you hold calendar.event.view.
 * Busy time brought in from someone's own calendar shows to others as
 * "Busy" only (see CalendarPresenter). Guests never see calendars.
 */
final readonly class CalendarAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function can(string $permission, ?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide($permission);
        }

        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    public function isStaff(): bool
    {
        $companies = $this->access->companiesWhere(Permissions::VIEW);

        return $this->access->allowsGroupWide(Permissions::VIEW) || $companies !== []
            || array_filter($this->access->companiesWhere('work.job.view'), fn (string $c): bool => ! $this->access->isGuestIn($c)) !== [];
    }

    /**
     * @param  Builder<CalendarEvent>  $query
     * @return Builder<CalendarEvent>
     */
    public function visible(Builder $query): Builder
    {
        $me = $this->me();
        $companies = array_values(array_filter($this->access->companiesWhere(Permissions::VIEW), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $groupWide = $this->access->allowsGroupWide(Permissions::VIEW);

        return $query->where(function (Builder $q) use ($me, $companies, $groupWide): void {
            $q->where('organiser_id', $me)
                ->orWhereRaw('?::uuid = ANY (attendee_ids)', [$me])
                ->orWhereIn('company_id', $companies);
            if ($companies !== []) {
                $q->orWhere('kind', 'external'); // colleagues' busy times (shown only as "Busy")
            }
            if ($groupWide) {
                $q->orWhereNotNull('id');
            }
        });
    }

    public function event(string $id): CalendarEvent
    {
        return $this->visible(CalendarEvent::query())->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This calendar entry doesn’t exist or you can’t see it.');
    }

    /** May change the entry: its organiser, or someone who books for others in its company. */
    public function assertChange(CalendarEvent $event): void
    {
        if ($event->kind === 'external') {
            throw new ProblemException(422, 'external', 'Change it in your own calendar', 'This comes from your Outlook or Google calendar. Change it there.');
        }
        if ($event->organiser_id !== $this->me() && ! $this->can(Permissions::SCHEDULE, $event->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who booked this, or a supervisor, can change it.');
        }
    }
}
