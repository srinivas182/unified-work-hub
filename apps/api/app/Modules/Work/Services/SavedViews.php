<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Models\SavedView;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Saved lists, boards and timelines. Anyone can save their own; people with
 * "share views" can share one with a company, and group admins with everyone.
 */
final readonly class SavedViews
{
    public function __construct(private JobAccess $access) {}

    /** @return Collection<int, SavedView> */
    public function forMe(): Collection
    {
        $me = $this->access->userId();

        return SavedView::query()->where(fn (Builder $q) => $q->where('user_id', $me)->orWhereNull('user_id'))
            ->orderByRaw('user_id is null')->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  'me'|'company'|'group'  $scope
     */
    public function save(?SavedView $view, string $name, string $layout, array $filters, string $scope, ?string $companyId): SavedView
    {
        $me = $this->access->userId();
        if ($view !== null) {
            $this->assertMayChange($view);
        }
        if ($scope !== 'me') {
            $target = $scope === 'company' ? $companyId : null;
            if ($scope === 'company' && ($target === null || ! $this->access->can(Permissions::VIEW_SHARE, $target))) {
                throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t share views with this company.');
            }
            if ($scope === 'group' && ! $this->access->canGroupWide(Permissions::VIEW_SHARE)) {
                throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only group admins can share views with every company.');
            }
        }

        $view ??= new SavedView;
        $view->fill([
            'name' => $name,
            'layout' => $layout,
            'filters' => $filters,
            'user_id' => $scope === 'me' ? $me : null,
            'company_id' => $scope === 'company' ? $companyId : null,
        ])->save();

        return $view;
    }

    public function delete(SavedView $view): void
    {
        $this->assertMayChange($view);
        $view->delete();
    }

    private function assertMayChange(SavedView $view): void
    {
        $mine = $view->user_id === $this->access->userId();
        $shared = $view->user_id === null && ($view->company_id !== null
            ? $this->access->can(Permissions::VIEW_SHARE, $view->company_id)
            : $this->access->canGroupWide(Permissions::VIEW_SHARE));
        if (! $mine && ! $shared) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change this view.');
        }
    }
}
