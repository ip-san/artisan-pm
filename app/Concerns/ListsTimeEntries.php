<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\QueryType;
use App\Models\Project;
use App\Models\Query as SavedQuery;
use App\Models\TimeEntry;
use App\Support\Format\DateTimes;
use App\Support\Format\Hours;
use App\Support\Query\ColumnSort;
use App\Support\Query\ListDefaults;
use App\Support\Query\TimeEntryColumns;
use App\Support\Query\TimeEntryFilterFieldRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The list side shared by a project's time entry list and the
 * cross-project one (Redmine's TimelogController#index): the filtered and
 * sorted entries, their grouping and totals, the selectable columns and
 * each cell's text, the sort and grouping state, and what a saved query
 * stores. The component provides the projects the list covers
 * (timeEntryListProjects()), how the hours cell reads (hoursCell()), its
 * $columns and the computed engine(); it uses InteractsWithQueryFilters and
 * ManagesSavedQueries.
 */
trait ListsTimeEntries
{
    /**
     * The entry's own columns Redmine's TimeEntryQuery gives no :sortable
     * statement: their headings are not sort buttons.
     *
     * @var array<int, string>
     */
    public const array UNSORTABLE_COLUMNS = ['comments'];

    #[Url]
    public ?string $sortKey = 'spent_on';

    #[Url]
    public string $sortDirection = 'desc';

    #[Url]
    public ?string $groupBy = null;

    /** @var array<int, bool> issue id => whether the viewer may see it */
    private array $issueVisibility = [];

    /**
     * The projects whose entries the list shows.
     *
     * @return Collection<int, Project>
     */
    abstract protected function timeEntryListProjects(): Collection;

    abstract protected function hoursCell(TimeEntry $entry): string;

    /**
     * The issue relation eager-loaded with every entry.
     */
    protected function timeEntryIssueRelation(): string
    {
        return 'issue';
    }

    /**
     * The translated header labels of the time entry columns.
     *
     * @return array<string, string>
     */
    public function displayColumnLabels(): array
    {
        return ListDefaults::timeEntryColumnLabels();
    }

    /**
     * Shows a saved query the viewer may see: its filters, columns (the
     * given defaults when it names none), grouping and first sort level.
     *
     * @param  array<int, string>  $defaultColumns
     */
    private function openSavedTimeEntryQuery(SavedQuery $query, array $defaultColumns): void
    {
        abort_unless($query->visibleTo(auth()->user()), 403);

        $this->applySavedQueryFilters($query);

        $this->columns = $query->column_names !== [] ? $query->column_names : $defaultColumns;
        $this->groupBy = $query->group_by;

        $this->sortKey = null;
        $this->sortDirection = 'asc';

        if ($query->sort_criteria !== [] && $query->sort_criteria !== null) {
            [$this->sortKey, $this->sortDirection] = $query->sort_criteria[0];
        }

        unset($this->timeEntries, $this->groupedTimeEntries);
    }

    protected function savedQueryType(): QueryType
    {
        return QueryType::TimeEntry;
    }

    /**
     * @return array<string, mixed>
     */
    protected function savedQueryAttributes(): array
    {
        return [
            'column_names' => $this->columns,
            'sort_criteria' => $this->sortKey ? [[$this->sortKey, $this->sortDirection]] : [],
            'group_by' => $this->groupBy,
        ];
    }

    /**
     * @return Builder<TimeEntry>
     */
    private function filteredTimeEntriesQuery(): Builder
    {
        $query = TimeEntry::query()
            ->visibleToAcrossProjects(auth()->user(), $this->timeEntryListProjects())
            ->with(['project', 'user', 'author', 'activity', $this->timeEntryIssueRelation(), 'customFieldValues', ...TimeEntryColumns::relations([...$this->columns, ...($this->groupBy !== null ? [$this->groupBy] : [])])]);

        $query = $this->engine->applyFilters($query, $this->builtFilters());

        // Redmine's TimeEntryQuery#results_scope: the group column first
        // (group_by_sort_order), then the sort (spent_on newest first when
        // none is chosen), then time_entries.id.
        $criteria = $this->sortKey !== null ? [$this->sortKey, $this->sortDirection] : ['spent_on', 'desc'];

        if ($this->groupBy !== null && $this->isSortableColumn($this->groupBy)) {
            $groupDirection = match (true) {
                $this->groupBy === $criteria[0] => $criteria[1],
                in_array($this->groupBy, ColumnSort::TIME_ENTRY_DESCENDING_FIRST, true) => 'desc',
                default => 'asc',
            };
            $query = $this->applyColumnSort($query, $this->groupBy, $groupDirection);
        }

        if ($this->isSortableColumn($criteria[0])) {
            $query = $this->applyColumnSort($query, $criteria[0], $criteria[1]);
        }

        $query->orderBy($query->qualifyColumn('id'));

        return $query;
    }

    /**
     * One page of the filtered entries; the totals and the group subtotals
     * below still cover every matching entry.
     *
     * @return LengthAwarePaginator<int, TimeEntry>
     */
    #[Computed]
    public function timeEntries(): LengthAwarePaginator
    {
        return $this->filteredTimeEntriesQuery()->paginate($this->pageSize());
    }

    /**
     * @return Collection<string, EloquentCollection<int, TimeEntry>>
     */
    #[Computed]
    public function groupedTimeEntries(): Collection
    {
        $entries = $this->timeEntries->getCollection();

        if ($this->groupBy === null) {
            return collect(['' => $entries]);
        }

        return $entries->groupBy(fn (TimeEntry $entry) => $this->columnValue($entry, $this->groupBy));
    }

    /**
     * Entry count and hours of every group across all pages (Redmine's group
     * totals), keyed like groupedTimeEntries. Only computed while grouping,
     * which reads every matching entry.
     *
     * @return array<string, array{count: int, hours: string}>
     */
    #[Computed]
    public function groupSubtotals(): array
    {
        if ($this->groupBy === null) {
            return [];
        }

        return $this->filteredTimeEntriesQuery()->get()
            ->groupBy(fn (TimeEntry $entry) => $this->columnValue($entry, $this->groupBy))
            ->map(fn (EloquentCollection $entries) => [
                'count' => $entries->count(),
                'hours' => Hours::format((float) $entries->sum('hours')),
            ])
            ->all();
    }

    /**
     * Orders $query by one column: the issue and custom field columns
     * through TimeEntryColumns, which sees only what the viewer may see;
     * the rest through the engine.
     *
     * @param  Builder<TimeEntry>  $query
     * @return Builder<TimeEntry>
     */
    private function applyColumnSort(Builder $query, string $key, string $direction): Builder
    {
        if (TimeEntryColumns::handles($key)) {
            $this->extraColumns->applySort($query, $key, $direction);

            return $query;
        }

        return $this->engine->applySort($query, [[$key, $direction]], TimeEntryFilterFieldRegistry::sortOnlyFields());
    }

    /**
     * Whether the column has a :sortable statement in Redmine's
     * TimeEntryQuery, so its heading sorts the list.
     */
    public function isSortableColumn(string $key): bool
    {
        if (TimeEntryColumns::handles($key)) {
            return array_key_exists($key, $this->availableColumns) && $this->extraColumns->sortable($key);
        }

        return array_key_exists($key, $this->displayColumnLabels()) && ! in_array($key, self::UNSORTABLE_COLUMNS, true);
    }

    public function sortBy(string $key): void
    {
        if (! $this->isSortableColumn($key)) {
            return;
        }

        $this->sortDirection = ColumnSort::direction($this->sortKey, $this->sortDirection, $key, ColumnSort::TIME_ENTRY_DESCENDING_FIRST);
        $this->sortKey = $key;

        $this->resetPage();
    }

    /**
     * The selectable columns: the fixed ones plus the issue's attributes and
     * the custom field columns the viewer may see in a project the list
     * covers; each row shows a field only where the viewer may see it
     * (TimeEntryColumns).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function availableColumns(): array
    {
        return [...$this->displayColumnLabels(), ...$this->extraColumns->labels()];
    }

    #[Computed]
    public function extraColumns(): TimeEntryColumns
    {
        return new TimeEntryColumns(auth()->user(), $this->timeEntryListProjects());
    }

    /**
     * Whether the viewer may see the entry's issue: an entry logged on an
     * issue the viewer cannot see shows only its number, as in Redmine
     * (format_object links an issue only when it is visible).
     */
    public function issueIsVisible(TimeEntry $entry): bool
    {
        if ($entry->issue === null) {
            return false;
        }

        return $this->issueVisibility[$entry->issue->id] ??= Gate::allows('view', $entry->issue);
    }

    public function columnValue(TimeEntry $entry, string $key): string
    {
        if (TimeEntryColumns::handles($key)) {
            // Only a column the viewer is offered: a URL or saved query
            // naming a role-restricted field shows nothing.
            return array_key_exists($key, $this->availableColumns) ? $this->extraColumns->value($entry, $key) : '';
        }

        return match ($key) {
            'project_id' => $entry->project->name,
            'user_id' => $entry->user->displayName(),
            'activity_id' => $entry->activity->name,
            'spent_on' => DateTimes::date($entry->spent_on),
            'created_at' => DateTimes::dateTime($entry->created_at) ?? '',
            'tweek' => (string) $entry->spent_on->isoWeek(),
            'author_id' => $entry->author?->displayName() ?? '',
            'hours' => $this->hoursCell($entry),
            'issue_id' => $entry->issue ? ($this->issueIsVisible($entry) ? "#{$entry->issue->id} {$entry->issue->subject}" : "#{$entry->issue->id}") : '',
            'comments' => (string) $entry->comments,
            default => '',
        };
    }

    #[Computed]
    public function totalHours(): string
    {
        return Hours::format((float) $this->filteredTimeEntriesQuery()->reorder()->sum('time_entries.hours'));
    }
}
