<?php

declare(strict_types=1);

namespace App\Support\Query;

/**
 * What a click on a column heading does to a list's sort, as Redmine's
 * QueriesHelper#column_header and SortCriteria#add: the column already
 * sorted first flips direction; any other column starts in its
 * QueryColumn default_order — descending for ids, priorities, timestamps
 * and hour totals, ascending otherwise — and becomes the first key,
 * pushing the earlier keys down.
 */
final class ColumnSort
{
    /**
     * The issue list's columns whose first click sorts descending.
     *
     * @var array<int, string>
     */
    public const array ISSUE_DESCENDING_FIRST = ['id', 'parent_id', 'priority_id', 'updated_at', 'total_estimated_hours', 'created_at', 'closed_on', 'spent_hours', 'total_spent_hours'];

    /**
     * The time entry list's columns whose first click sorts descending.
     *
     * @var array<int, string>
     */
    public const array TIME_ENTRY_DESCENDING_FIRST = ['spent_on', 'created_at', 'issue_parent'];

    /**
     * The project list's columns whose first click sorts descending.
     *
     * @var array<int, string>
     */
    public const array PROJECT_DESCENDING_FIRST = ['parent_id', 'created_at', 'updated_at'];

    /**
     * The direction a click on $clicked sorts in, given the list's current
     * first sort key and direction.
     *
     * @param  array<int, string>  $descendingFirst
     */
    public static function direction(?string $currentKey, string $currentDirection, string $clicked, array $descendingFirst): string
    {
        if ($currentKey === $clicked) {
            return $currentDirection === 'asc' ? 'desc' : 'asc';
        }

        return in_array($clicked, $descendingFirst, true) ? 'desc' : 'asc';
    }

    /**
     * The criteria after a click on $clicked: it comes first, the earlier
     * keys follow without it, at most $limit in all.
     *
     * @param  array<int, array{0: string, 1: string}>  $criteria
     * @param  array<int, string>  $descendingFirst
     * @return array<int, array{0: string, 1: string}>
     */
    public static function criteriaAfterClick(array $criteria, string $clicked, array $descendingFirst, int $limit = 3): array
    {
        [$currentKey, $currentDirection] = $criteria[0] ?? [null, 'asc'];

        $rest = array_values(array_filter($criteria, fn (array $criterion) => $criterion[0] !== $clicked));

        return array_slice([[$clicked, self::direction($currentKey, $currentDirection, $clicked, $descendingFirst)], ...$rest], 0, $limit);
    }
}
