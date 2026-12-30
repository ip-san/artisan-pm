<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Support\Query\ColumnSort;
use App\Support\Query\ProjectFilterFieldRegistry;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The column picker and column sort of a project list (the projects page
 * and the administration's): which of ProjectFilterFieldRegistry's columns
 * are shown, in which order, and which one the list is sorted by. The
 * component paginates (resetPage()).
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
}
