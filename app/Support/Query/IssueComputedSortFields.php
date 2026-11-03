<?php

declare(strict_types=1);

namespace App\Support\Query;

use App\Enums\FilterFieldType;
use App\Models\Issue;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Authorization\AuthorizationService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * The issue list's computed columns that Redmine's IssueQuery sorts in SQL
 * though they are no plain column (issue_query.rb's available_columns
 * `:sortable` statements): the parent, the remaining and total estimates,
 * the spent and total spent time, the last updater and the private flag.
 * They only sort; filtering them, where Redmine offers it, stays with
 * IssueExtraFilterFields.
 *
 * Issues form an adjacency list here (parent_id) rather than Redmine's
 * nested set (root_id, lft, rgt), so a subtree is walked with a recursive
 * CTE. The CTEs are not correlated with the listed issue — MySQL and
 * MariaDB do not all accept an outer reference inside one — and the
 * listed issue is picked from their rows instead.
 */
final class IssueComputedSortFields
{
    /**
     * Every issue paired with itself and each of its descendants.
     */
    private const string SUBTREE_CTE = 'WITH RECURSIVE sort_subtree (ancestor_id, descendant_id) AS ('
        .'SELECT id, id FROM issues'
        .' UNION ALL SELECT sort_subtree.ancestor_id, sort_child.id FROM issues sort_child INNER JOIN sort_subtree ON sort_child.parent_id = sort_subtree.descendant_id)';

    /** @var ?Collection<int, Project> */
    private ?Collection $timeEntryProjects = null;

    /**
     * @param  Collection<int, Project>  $scopeProjects  the projects whose issues the list covers
     * @param  bool  $canViewTimeEntries  whether the list offers the spent time columns
     */
    public function __construct(
        private readonly Collection $scopeProjects,
        private readonly ?User $viewer,
        private readonly AuthorizationService $authorization,
        private readonly bool $canViewTimeEntries,
    ) {}

    /**
     * @return Collection<string, FilterableField>
     */
    public function fields(): Collection
    {
        $fields = collect([
            'parent_id' => $this->field('parent_id', FilterFieldType::IdList, $this->parentSort(...)),
            'estimated_remaining_hours' => $this->field('estimated_remaining_hours', FilterFieldType::Integer, fn (Builder $query, string $direction): Builder => $query->orderByRaw(
                "COALESCE({$query->qualifyColumn('estimated_hours')}, 0) * (100 - COALESCE({$query->qualifyColumn('done_ratio')}, 0)) / 100 {$direction}"
            )),
            'total_estimated_hours' => $this->field('total_estimated_hours', FilterFieldType::Integer, $this->totalEstimatedSort(...)),
            'last_updated_by' => $this->field('last_updated_by', FilterFieldType::Select, $this->lastUpdatedBySort(...)),
            'is_private' => $this->field('is_private', FilterFieldType::Select, fn (Builder $query, string $direction): Builder => $query->orderBy($query->qualifyColumn('is_private'), $direction)),
        ]);

        // Redmine's IssueQuery#available_columns offers the spent time
        // columns only to a viewer allowed view_time_entries somewhere.
        if ($this->canViewTimeEntries) {
            $fields->put('spent_hours', $this->field('spent_hours', FilterFieldType::Integer, $this->spentSort(...)));
            $fields->put('total_spent_hours', $this->field('total_spent_hours', FilterFieldType::Integer, $this->totalSpentSort(...)));
        }

        return $fields;
    }

    /**
     * @param  Closure(Builder<*>, string): Builder<*>  $sorter
     */
    private function field(string $key, FilterFieldType $type, Closure $sorter): FilterableField
    {
        return new CallbackFilter($key, $key, $type, [], fn (Builder $query): Builder => $query, sorter: $sorter);
    }

    /**
     * Redmine's ["issues.root_id", "issues.lft ASC"]: the trees by their
     * root in the chosen direction, each one in tree order (a parent before
     * its children, siblings by number — Redmine's lft follows the order
     * they were added in).
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    private function parentSort(Builder $query, string $direction): Builder
    {
        [$root, $path] = self::treePosition($query, $query->qualifyColumn('id'));

        return $query->orderByRaw("{$root} {$direction}")->orderByRaw("{$path} asc");
    }

    /**
     * The root's id and the tree order of the issue $issueId names (an SQL
     * expression), as two subqueries standing in for Redmine's root_id and
     * lft. The tree order is a path of zero-padded ids from the root, so it
     * compares as text.
     *
     * @param  Builder<*>|QueryBuilder  $query
     * @return array{0: string, 1: string}
     */
    public static function treePosition(Builder|QueryBuilder $query, string $issueId): array
    {
        $padded = fn (string $id): string => 'LPAD('.SqlDialect::castAsText($query, $id).", 20, '0')";
        // MySQL types a recursive CTE's column after its anchor row, so the
        // path is given room to grow; PostgreSQL's text has no limit.
        $anchorPath = SqlDialect::isMysqlFamily($query) ? "CAST({$padded('id')} AS CHAR(2000))" : $padded('id');
        $paths = 'WITH RECURSIVE sort_paths (id, root_id, path) AS ('
            ."SELECT id, id, {$anchorPath} FROM issues WHERE parent_id IS NULL"
            ." UNION ALL SELECT sort_child.id, sort_paths.root_id, CONCAT(sort_paths.path, {$padded('sort_child.id')})"
            .' FROM issues sort_child INNER JOIN sort_paths ON sort_child.parent_id = sort_paths.id)';

        return [
            "({$paths} SELECT sort_paths.root_id FROM sort_paths WHERE sort_paths.id = {$issueId})",
            "({$paths} SELECT sort_paths.path FROM sort_paths WHERE sort_paths.id = {$issueId})",
        ];
    }

    /**
     * Redmine's total_estimated_hours: the estimates of the issue and of
     * its descendants the viewer may see (Issue.visible_condition).
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    private function totalEstimatedSort(Builder $query, string $direction): Builder
    {
        $visible = Issue::query()->select('issues.id')->visible($this->viewer);

        return $query->orderByRaw(
            'COALESCE(('.self::SUBTREE_CTE.' SELECT SUM(sort_subtasks.estimated_hours) FROM sort_subtree'
            .' INNER JOIN issues sort_subtasks ON sort_subtasks.id = sort_subtree.descendant_id'
            ." WHERE sort_subtree.ancestor_id = {$query->qualifyColumn('id')} AND sort_subtasks.id IN ({$visible->toSql()})), 0) {$direction}",
            $visible->getBindings(),
        );
    }

    /**
     * Redmine's spent_hours column: the hours logged on the issue itself
     * that the viewer may see (TimeEntry.visible_condition).
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    private function spentSort(Builder $query, string $direction): Builder
    {
        $visible = $this->visibleTimeEntryIds();

        return $query->orderByRaw(
            "COALESCE((SELECT SUM(sort_entries.hours) FROM time_entries sort_entries WHERE sort_entries.issue_id = {$query->qualifyColumn('id')}"
            ." AND sort_entries.id IN ({$visible->toSql()})), 0) {$direction}",
            $visible->getBindings(),
        );
    }

    /**
     * Redmine's total_spent_hours column: the visible hours of the issue
     * and all of its descendants.
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    private function totalSpentSort(Builder $query, string $direction): Builder
    {
        $visible = $this->visibleTimeEntryIds();

        return $query->orderByRaw(
            'COALESCE(('.self::SUBTREE_CTE.' SELECT SUM(sort_entries.hours) FROM sort_subtree'
            .' INNER JOIN time_entries sort_entries ON sort_entries.issue_id = sort_subtree.descendant_id'
            ." WHERE sort_subtree.ancestor_id = {$query->qualifyColumn('id')} AND sort_entries.id IN ({$visible->toSql()})), 0) {$direction}",
            $visible->getBindings(),
        );
    }

    /**
     * Redmine's User.fields_for_order_statement("last_journal_user"): the
     * author of the newest journal the viewer may read (public notes, their
     * own, and private ones where they hold view_private_notes), by name in
     * the user_format order. An issue without such a journal sorts as NULL.
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    private function lastUpdatedBySort(Builder $query, string $direction): Builder
    {
        $readable = ['sort_journals.private_notes = ?'];
        $bindings = [false];

        if ($this->viewer !== null) {
            $readable[] = 'sort_journals.user_id = ?';
            $bindings[] = $this->viewer->id;
        }

        $privateNoteProjectIds = $this->viewer?->is_admin
            ? null
            : $this->scopeProjects->filter(fn (Project $project) => $this->authorization->can($this->viewer, 'view_private_notes', $project))->pluck('id')->all();

        if ($privateNoteProjectIds === null) {
            $readable = ['1 = 1'];
            $bindings = [];
        } elseif ($privateNoteProjectIds !== []) {
            $readable[] = $query->qualifyColumn('project_id').' IN ('.implode(', ', array_fill(0, count($privateNoteProjectIds), '?')).')';
            array_push($bindings, ...$privateNoteProjectIds);
        }

        $lastJournal = 'SELECT MAX(sort_journals.id) FROM journals sort_journals'
            ." WHERE sort_journals.issue_id = {$query->qualifyColumn('id')} AND (".implode(' OR ', $readable).')';

        foreach ([...User::orderExpressionsForFormat('last_journal_user'), 'last_journal_user.id'] as $expression) {
            $query->orderByRaw(
                "(SELECT {$expression} FROM users last_journal_user INNER JOIN journals last_journal ON last_journal.user_id = last_journal_user.id"
                ." WHERE last_journal.id = ({$lastJournal})) {$direction}",
                $bindings,
            );
        }

        return $query;
    }

    /**
     * The time entries the viewer may see in any project (Redmine's
     * TimeEntry.visible_condition is not limited to the listed projects: a
     * subtask may live in another one).
     *
     * @return Builder<TimeEntry>
     */
    private function visibleTimeEntryIds(): Builder
    {
        $this->timeEntryProjects ??= $this->authorization->issueProjects($this->viewer)
            ->filter(fn (Project $project) => $this->authorization->can($this->viewer, 'view_time_entries', $project))
            ->values();

        return TimeEntry::query()->select('time_entries.id')->visibleToAcrossProjects($this->viewer, $this->timeEntryProjects);
    }
}
