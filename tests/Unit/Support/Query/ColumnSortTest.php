<?php

use App\Support\Query\ColumnSort;

test('a column starts in its default order and flips when clicked again', function () {
    expect(ColumnSort::direction('subject', 'asc', 'created_at', ColumnSort::ISSUE_DESCENDING_FIRST))->toBe('desc')
        ->and(ColumnSort::direction('subject', 'asc', 'tracker_id', ColumnSort::ISSUE_DESCENDING_FIRST))->toBe('asc')
        ->and(ColumnSort::direction('created_at', 'desc', 'created_at', ColumnSort::ISSUE_DESCENDING_FIRST))->toBe('asc')
        ->and(ColumnSort::direction(null, 'asc', 'spent_on', ColumnSort::TIME_ENTRY_DESCENDING_FIRST))->toBe('desc');
});

test('the clicked column comes first and pushes the earlier keys down', function () {
    $criteria = [['tracker_id', 'asc'], ['subject', 'desc'], ['status_id', 'asc']];

    expect(ColumnSort::criteriaAfterClick($criteria, 'priority_id', ColumnSort::ISSUE_DESCENDING_FIRST))
        ->toBe([['priority_id', 'desc'], ['tracker_id', 'asc'], ['subject', 'desc']])
        ->and(ColumnSort::criteriaAfterClick($criteria, 'subject', ColumnSort::ISSUE_DESCENDING_FIRST))
        ->toBe([['subject', 'asc'], ['tracker_id', 'asc'], ['status_id', 'asc']])
        ->and(ColumnSort::criteriaAfterClick($criteria, 'tracker_id', ColumnSort::ISSUE_DESCENDING_FIRST))
        ->toBe([['tracker_id', 'desc'], ['subject', 'desc'], ['status_id', 'asc']])
        ->and(ColumnSort::criteriaAfterClick([], 'subject', ColumnSort::ISSUE_DESCENDING_FIRST))
        ->toBe([['subject', 'asc']]);
});
