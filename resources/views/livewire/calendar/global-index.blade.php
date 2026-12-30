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

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm" data-calendar-saved-queries>
        <span class="text-neutral-500">{{ __('保存済みクエリ:') }}</span>
        @forelse ($this->savedQueries as $savedQuery)
            <x-saved-query-pill :query="$savedQuery" />
        @empty
            <span class="text-neutral-500">{{ __('なし') }}</span>
        @endforelse
        @if ($this->canSaveQueries)
            <button wire:click="$toggle('showSaveForm')" class="ml-2 text-sm text-brand-bold hover:underline">{{ __('クエリを保存') }}</button>
        @endif
    </div>
    @if ($showSaveForm)
        <div class="mb-4">
            <x-saved-query-save-form
                :can-manage-public-queries="$this->canManagePublicQueries"
                :visibility="$newQueryVisibility"
                :roles="$this->availableRoles"
                :editing="$editingQueryId !== null" />
        </div>
    @endif

    <div class="mb-4 rounded-md border border-neutral-200 bg-surface p-4">
        <x-query-filter-builder :engine="$this->engine" :active-filter-keys="$activeFilterKeys" :filter-operators="$filterOperators" />

        <div class="mt-3">
            <button wire:click="applyFilters" class="btn btn-primary">
                {{ __('絞り込み適用') }}
            </button>
        </div>
    </div>

    <div class="overflow-x-auto rounded-md border border-neutral-200 bg-surface">
        <table class="w-full table-fixed divide-y divide-neutral-200 text-sm">
            <thead class="bg-neutral-50 text-xs uppercase text-neutral-500">
                <tr>
                    @foreach ($this->weekdayLabels as $label)
                        <th class="px-2 py-2 text-center">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-100">
                @foreach ($this->weeks as $week)
                    <tr wire:key="week-{{ $week[0]['date']->toDateString() }}" class="align-top">
                        @foreach ($week as $day)
                            <td wire:key="day-{{ $day['date']->toDateString() }}"
                                class="h-28 px-2 py-1 {{ $day['isCurrentMonth'] ? 'bg-surface' : 'bg-neutral-50 text-neutral-500' }}">
                                <div class="text-xs {{ $day['date']->toDateString() === \App\Support\Format\DateTimes::today()->toDateString() ? 'font-bold text-brand-bold' : 'text-neutral-500' }}">
                                    {{ $day['date']->day }}
                                </div>
                                <ul class="mt-1 space-y-0.5">
                                    @foreach ($day['entries'] as $entry)
                                        @if ($entry['marker'] === 'version')
                                            <li class="truncate" wire:key="cal-{{ $day['date']->toDateString() }}-version-{{ $entry['version']->id }}">
                                                <span class="text-xs text-neutral-500" title="{{ __('バージョンの期日') }}">📦</span>
                                                <a href="{{ route('versions.roadmap', $entry['version']->project) }}#roadmap-version-{{ $entry['version']->id }}"
                                                    class="text-xs text-brand-bold hover:underline"
                                                    title="{{ __(':project — バージョン: :name', ['project' => $entry['version']->project->name, 'name' => $entry['version']->name]) }}">
                                                    {{ $entry['version']->project->identifier }} {{ $entry['version']->name }}
                                                </a>
                                            </li>
                                            @continue
                                        @endif
                                        @php $issue = $entry['issue']; @endphp
                                        <li class="truncate" wire:key="cal-{{ $day['date']->toDateString() }}-{{ $issue->id }}-{{ $entry['marker'] }}">
                                            @php [$markerLabel, $markerSymbol] = match ($entry['marker']) { 'start' => [__('開始日'), '▶'], 'due' => [__('期日'), '◀'], default => [__('開始日=期日'), '◆'] }; @endphp
                                            <span class="text-xs text-neutral-500" title="{{ $markerLabel }}">{{ $markerSymbol }}</span>
                                            <a href="{{ route('issues.show', [$issue->project, $issue]) }}"
                                                class="text-xs text-brand-bold hover:underline"
                                                title="{{ $issue->project->name }} — {{ $issue->tracker->name }} #{{ $issue->id }}: {{ $issue->subject }}">
                                                {{ $issue->project->identifier }} #{{ $issue->id }} {{ $issue->subject }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
