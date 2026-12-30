<?php

use App\Concerns\DrawsMonthCalendar;
use App\Concerns\InteractsWithQueryFilters;
use App\Concerns\UsesSavedIssueQueriesForFiltering;
use App\Models\Project;
use App\Support\Issues\SubprojectScope;
use App\Support\Query\IssueFilterFieldRegistry;
use App\Support\Query\QueryFilterEngine;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    use DrawsMonthCalendar;
    use InteractsWithQueryFilters;
    use UsesSavedIssueQueriesForFiltering;

    public Project $project;

    protected function queryScopeProject(): ?Project
    {
        return $this->project;
    }

    protected function calendarProjects(): Collection
    {
        return $this->scopeProjects;
    }

    public function mount(Project $project): void
    {
        $this->authorize('viewCalendar', $project);

        $this->project = $project;
        $this->defaultToCurrentMonth();

        // Redmine's calendar?query_id=: opens on a saved issue query.
        if (request()->filled('query_id')) {
            $this->loadQuery(request()->integer('query_id'));
        }
    }

    #[Computed]
    public function engine(): QueryFilterEngine
    {
        return new QueryFilterEngine(IssueFilterFieldRegistry::forProject($this->project, scopeProjects: $this->scopeProjects));
    }

    /**
     * The project plus, with display_subprojects_issues on, the subprojects
     * whose issues and versions the calendar also shows (Redmine's calendar
     * goes through the issue query's project_statement).
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function scopeProjects(): Collection
    {
        return SubprojectScope::projectsForIssues($this->project, auth()->user(), $this->builtFilters());
    }

    public function applyFilters(): void
    {
        unset($this->weeks, $this->scopeProjects, $this->engine);
    }
}; ?>

<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold text-neutral-900">{{ __(':project — カレンダー', ['project' => $project->name]) }}</h1>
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

    <x-calendar.month-grid :weekday-labels="$this->weekdayLabels" :weeks="$this->weeks" />
</div>
