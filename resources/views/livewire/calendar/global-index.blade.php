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
        <div class="flex items-center gap-3">
            <button wire:click="previousMonth" class="rounded-md border border-neutral-300 px-3 py-1.5 text-sm text-neutral-700 hover:bg-neutral-50">‹</button>
            <span class="text-sm font-medium text-neutral-900">{{ \App\Support\Format\DateTimes::hasDateFormat() ? \App\Support\Format\DateTimes::month(sprintf('%04d-%02d-01', $year, $month)) : __(':year年:month月', ['year' => $year, 'month' => $month]) }}</span>
            <button wire:click="nextMonth" class="rounded-md border border-neutral-300 px-3 py-1.5 text-sm text-neutral-700 hover:bg-neutral-50">›</button>
        </div>
    </div>

    <x-saved-query-bar data-calendar-saved-queries
        :saved-queries="$this->savedQueries"
        :can-save="$this->canSaveQueries"
        :show-save-form="$showSaveForm"
        :can-manage-public-queries="$showSaveForm && $this->canManagePublicQueries"
        :visibility="$newQueryVisibility"
        :roles="$showSaveForm ? $this->availableRoles : collect()"
        :editing="$editingQueryId !== null" />

    <div class="mb-4 rounded-md border border-neutral-200 bg-surface p-4">
        <x-query-filter-builder :engine="$this->engine" :active-filter-keys="$activeFilterKeys" :filter-operators="$filterOperators" />

        <div class="mt-3">
            <button wire:click="applyFilters" class="btn btn-primary">
                {{ __('絞り込み適用') }}
            </button>
        </div>
    </div>

    <x-calendar.month-grid :weekday-labels="$this->weekdayLabels" :weeks="$this->weeks" show-project />
</div>
