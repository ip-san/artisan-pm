<?php

use App\Concerns\DrawsMonthCalendar;
use App\Concerns\InteractsWithQueryFilters;
use App\Concerns\UsesSavedIssueQueriesForFiltering;
use App\Models\Project;
use App\Support\Query\IssueFilterFieldRegistry;
use App\Support\Query\QueryFilterEngine;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Illuminate\Support\Facades\Gate;

/**
 * Redmine's top-level IssuesController#calendar (no project_id) — the same
 * month grid as calendar.index, but across every project the viewer can
 * view_calendar in. Reuses Issue::scopeVisibleToAcrossProjects() exactly
 * as issues.global-index does; weeks()'s grid-building logic is otherwise
 * unchanged. The one new piece is a per-entry project label, since a
 * day cell here can mix issues from several projects.
 */
new #[Layout('components.layouts.app')] class extends Component
{
    use DrawsMonthCalendar;
    use InteractsWithQueryFilters;
    use UsesSavedIssueQueriesForFiltering;

    protected function queryScopeProject(): ?Project
    {
        return null;
    }

    protected function calendarProjects(): Collection
    {
        return $this->visibleProjects;
    }

    public function mount(): void
    {
        $this->authorize('viewCalendarGlobally');

        $this->defaultToCurrentMonth();

        // Redmine's calendar?query_id=: opens on a saved issue query.
        if (request()->filled('query_id')) {
            $this->loadQuery(request()->integer('query_id'));
        }
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function visibleProjects(): Collection
    {
        return Project::query()
            ->get()
            ->filter(fn (Project $project) => Gate::allows('viewCalendar', $project))
            ->values();
    }

    #[Computed]
    public function engine(): QueryFilterEngine
    {
        return new QueryFilterEngine(IssueFilterFieldRegistry::forProjects($this->visibleProjects));
    }

    public function applyFilters(): void
    {
        unset($this->weeks);
    }
}; ?>

<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold text-neutral-900">{{ __('カレンダー(全プロジェクト)') }}</h1>
        <x-calendar.month-nav :year="$year" :month="$month" />
    </div>

    <x-saved-query-bar data-calendar-saved-queries
        :saved-queries="$this->savedQueries"
        :can-save="$this->canSaveQueries"
        :show-save-form="$showSaveForm"
        :can-manage-public-queries="$showSaveForm && $this->canManagePublicQueries"
        :visibility="$newQueryVisibility"
        :roles="$showSaveForm ? $this->availableRoles : collect()"
        :editing="$editingQueryId !== null" />

    <x-query-filter-panel :engine="$this->engine" :active-filter-keys="$activeFilterKeys" :filter-operators="$filterOperators" />

    <x-calendar.month-grid :weekday-labels="$this->weekdayLabels" :weeks="$this->weeks" show-project />
</div>
