<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Models\Job;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Turns list, board and timeline filters into a query, always within what
 * the person may see. Filters are the same data saved views store.
 */
final readonly class JobQuery
{
    public function __construct(private JobAccess $access) {}

    /**
     * @param  array<string, mixed>  $f  company_id, type, status, category (list), priority (list),
     *                                   owner ("me", "none" or a user id), due ("overdue", "today", "week"),
     *                                   watching (bool), open (bool: not finished), q, archived (bool), from/to (timeline window)
     * @return Builder<Job>
     */
    public function build(array $f): Builder
    {
        $q = $this->access->visible(Job::query());
        $me = $this->access->userId();

        empty($f['archived']) ? $q->whereNull('archived_at') : $q->whereNotNull('archived_at');
        if (is_string($f['company_id'] ?? null)) {
            $q->where('company_id', $f['company_id']);
        }
        if (is_string($f['client'] ?? null)) {
            $q->where('client_id', $f['client']);
        }
        if (is_string($f['type'] ?? null)) {
            $q->where('job_type_id', $f['type']);
        }
        if (is_string($f['status'] ?? null)) {
            $q->where('status', $f['status']);
        }
        foreach (['category' => 'status_category', 'priority' => 'priority'] as $key => $column) {
            if (is_array($f[$key] ?? null) && $f[$key] !== []) {
                $q->whereIn($column, array_values(array_filter($f[$key], is_string(...))));
            }
        }
        match ($f['owner'] ?? null) {
            null => null,
            'me' => $q->where('owner_id', $me),
            'none' => $q->whereNull('owner_id'),
            default => is_string($f['owner']) ? $q->where('owner_id', $f['owner']) : null,
        };
        $tz = 'Africa/Johannesburg';
        match ($f['due'] ?? null) {
            'overdue' => $q->where('due_at', '<', now())->whereIn('status_category', ['open', 'active']),
            'today' => $q->whereBetween('due_at', [now($tz)->startOfDay()->utc(), now($tz)->endOfDay()->utc()]),
            'week' => $q->whereBetween('due_at', [now(), now()->addDays(7)]),
            default => null,
        };
        if (! empty($f['open'])) {
            $q->whereIn('status_category', ['open', 'active']); // not finished: the phone's "My work"
        }
        if (! empty($f['watching'])) {
            $q->whereHas('watchers', fn (Builder $w) => $w->where('user_id', $me));
        }
        if (is_string($f['q'] ?? null) && trim($f['q']) !== '') {
            $term = trim($f['q']);
            $q->where(fn (Builder $s) => $s->where('reference', 'ilike', addcslashes($term, '%_\\').'%')
                ->orWhere('title', 'ilike', '%'.addcslashes($term, '%_\\').'%'));
        }
        if (isset($f['from'], $f['to']) && $f['from'] instanceof Carbon && $f['to'] instanceof Carbon) {
            // Timeline: jobs whose dates overlap the window.
            $q->where(fn (Builder $w) => $w->where('due_at', '>=', $f['from'])->orWhere('starts_at', '>=', $f['from']))
                ->where(fn (Builder $w) => $w->where('starts_at', '<=', $f['to'])->orWhere(fn (Builder $n) => $n->whereNull('starts_at')->where('due_at', '<=', $f['to'])));
        }

        return $q;
    }
}
