<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\ProjectStatus;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Support\Format\DateTimes;
use App\Support\Query\ColumnSort;
use App\Support\Query\ProjectFilterFieldRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The column picker and column sort of a project list (the projects page
 * and the administration's): which of ProjectFilterFieldRegistry's columns
 * are shown, in which order, which one the list is sorted by, and each
 * cell's text. The component paginates (resetPage()) and computes the
 * listed projects' lastActivityDates.
 */
trait ListsProjectColumns
{
    /** @var array<int, string> */
    #[Url]
    public array $columns = [];

    #[Url]
    public ?string $sortKey = null;

    #[Url]
    public string $sortDirection = 'asc';

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function availableColumns(): array
    {
        return ProjectFilterFieldRegistry::columns(auth()->user());
    }

    /**
     * The chosen columns that exist, in the chosen order; the defaults when
     * none of them do.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function visibleColumns(): array
    {
        $chosen = array_values(array_filter($this->columns, fn ($key) => is_string($key) && array_key_exists($key, $this->availableColumns)));

        return $chosen === [] ? ProjectFilterFieldRegistry::defaultColumns() : array_values(array_unique($chosen));
    }

    public function sortBy(string $key): void
    {
        if (! ProjectFilterFieldRegistry::isSortable($key, $this->availableColumns)) {
            return;
        }

        $this->sortDirection = ColumnSort::direction($this->sortKey, $this->sortDirection, $key, ColumnSort::PROJECT_DESCENDING_FIRST);
        $this->sortKey = $key;

        $this->resetPage();
    }

    /**
     * Back to the tree order: drops the sort (filters stay).
     */
    public function clearSort(): void
    {
        $this->sortKey = null;
        $this->sortDirection = 'asc';
        $this->resetPage();
    }

    /**
     * The plain-text value of one column for one project.
     *
     * @param  Collection<int, Carbon>|null  $lastActivityDates  defaults to the listed projects' (lastActivityDates())
     */
    public function columnValue(Project $project, string $key, ?Collection $lastActivityDates = null): string
    {
        if (str_starts_with($key, 'cf_')) {
            return $project->customFieldValues
                ->where('custom_field_id', (int) substr($key, 3))
                ->map(fn (CustomFieldValue $value) => (string) $value->displayValue())
                ->filter(fn (string $value) => $value !== '')
                ->join(', ');
        }

        return match ($key) {
            'name' => $project->name,
            'identifier' => $project->identifier,
            'description' => Str::limit((string) $project->description, 255),
            'status' => match ($project->status) {
                ProjectStatus::Closed => __('クローズ'),
                ProjectStatus::Archived => __('アーカイブ済み'),
                default => __('アクティブ'),
            },
            'homepage' => (string) $project->homepage,
            'parent_id' => $this->parentColumnText($project),
            'is_public' => $project->is_public ? __('はい') : __('いいえ'),
            'created_at' => DateTimes::dateTime($project->created_at) ?? '',
            'updated_at' => DateTimes::dateTime($project->updated_at) ?? '',
            'last_activity_date' => DateTimes::date(($lastActivityDates ?? $this->lastActivityDates)->get($project->id)) ?? '',
            default => '',
        };
    }

    /**
     * What the "subproject of" column shows for a project.
     */
    protected function parentColumnText(Project $project): string
    {
        return (string) $project->parent?->name;
    }
}
