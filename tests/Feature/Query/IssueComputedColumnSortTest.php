<?php

use App\Enums\EnumerationType;
use App\Models\Enumeration;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Journal;
use App\Models\Member;
use App\Models\Project;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\Tracker;
use App\Models\User;
use Livewire\Livewire;

/**
 * Redmine's IssueQuery sorts these columns in SQL (issue_query.rb's
 * available_columns): the parent, the remaining and total estimates, the
 * spent and total spent time, the last updater and the private flag.
 *
 * @param  array<int, string>  $permissions
 * @param  array<string, mixed>  $roleAttributes
 */
function computedSortViewer(Project $project, array $permissions = ['view_issues', 'view_time_entries'], array $roleAttributes = []): User
{
    $user = User::factory()->create();
    Member::factory()->for($project)->for($user)->create()->roles()->attach(Role::factory()->create(['permissions' => $permissions, ...$roleAttributes]));

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function computedSortIssue(Project $project, array $attributes = []): Issue
{
    $tracker = Tracker::query()->first() ?? Tracker::factory()->create();
    $project->trackers()->syncWithoutDetaching([$tracker->id]);

    return Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id,
        'status_id' => IssueStatus::factory()->create()->id,
        'priority_id' => Enumeration::factory()->create()->id,
        ...$attributes,
    ]);
}

function computedSortTime(Issue $issue, User $user, float $hours): TimeEntry
{
    return TimeEntry::factory()->create([
        'project_id' => $issue->project_id,
        'issue_id' => $issue->id,
        'user_id' => $user->id,
        'activity_id' => Enumeration::factory()->create(['type' => EnumerationType::TimeEntryActivity->value])->id,
        'hours' => $hours,
    ]);
}

/**
 * The listed issue ids after a click on $column's heading (and, with
 * $clicks = 2, a second one that flips the direction).
 *
 * @param  array<int, string>  $columns
 * @return array<int, int>
 */
function computedSortOrder(User $viewer, Project $project, string $column, int $clicks = 1, array $columns = ['subject']): array
{
    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])
        ->set('statusFilter', 'all')
        ->set('columns', [...$columns, $column]);

    foreach (range(1, $clicks) as $ignored) {
        $list->call('sortBy', $column);
    }

    return $list->get('issues')->getCollection()->pluck('id')->all();
}

test('the headings of the columns Redmine sorts are sort buttons, the others are not', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project, ['view_issues', 'view_time_entries', 'set_issues_private']);
    computedSortIssue($project);

    $sortable = ['parent_id', 'estimated_remaining_hours', 'total_estimated_hours', 'spent_hours', 'total_spent_hours', 'last_updated_by', 'is_private'];
    $unsortable = ['parent_subject', 'relations', 'attachments', 'watchers'];

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])
        ->set('statusFilter', 'all')
        ->set('columns', ['subject', ...$sortable, ...$unsortable]);

    foreach ($sortable as $column) {
        $list->assertSeeHtml("sortBy('{$column}')");
    }

    foreach ($unsortable as $column) {
        $list->assertDontSeeHtml("sortBy('{$column}')");
    }

    expect(array_keys($list->instance()->sortableColumns()))
        ->toContain(...$sortable)
        ->not->toContain('parent_subject', 'relations', 'attachments', 'watchers', 'description', 'last_notes');
});

test('the spent time columns are not sortable without view_time_entries', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project, ['view_issues']);
    $more = computedSortIssue($project);
    $less = computedSortIssue($project);
    computedSortTime($more, User::factory()->create(), 5);
    computedSortTime($less, User::factory()->create(), 1);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])
        ->set('statusFilter', 'all')
        ->set('sortKey', 'spent_hours')
        ->set('sortDirection', 'desc')
        ->set('sortKey2', 'id')
        ->set('sortDirection2', 'desc');

    expect(array_keys($list->instance()->sortableColumns()))->not->toContain('spent_hours', 'total_spent_hours')
        ->and($list->get('issues')->getCollection()->pluck('id')->all())->toBe([$less->id, $more->id]);
});

test('the remaining estimate sorts by estimate times the part not done', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project);
    $mostlyDone = computedSortIssue($project, ['estimated_hours' => 10, 'done_ratio' => 90]);
    $untouched = computedSortIssue($project, ['estimated_hours' => 4, 'done_ratio' => 0]);
    $unestimated = computedSortIssue($project, ['estimated_hours' => null, 'done_ratio' => 0]);

    expect(computedSortOrder($viewer, $project, 'estimated_remaining_hours'))->toBe([$unestimated->id, $mostlyDone->id, $untouched->id])
        ->and(computedSortOrder($viewer, $project, 'estimated_remaining_hours', 2))->toBe([$untouched->id, $mostlyDone->id, $unestimated->id]);
});

test('the total estimate sorts by the visible subtree, largest first, and an invisible subtask does not count', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project, ['view_issues'], ['issues_visibility' => 'default']);
    $withVisibleChild = computedSortIssue($project, ['subject' => 'visible child', 'estimated_hours' => 1]);
    $visibleChild = computedSortIssue($project, ['parent_id' => $withVisibleChild->id, 'estimated_hours' => 5]);
    $grandchild = computedSortIssue($project, ['parent_id' => $visibleChild->id, 'estimated_hours' => 1]);
    $withHiddenChild = computedSortIssue($project, ['subject' => 'hidden child', 'estimated_hours' => 4]);
    computedSortIssue($project, ['parent_id' => $withHiddenChild->id, 'estimated_hours' => 100, 'is_private' => true]);
    $leaf = computedSortIssue($project, ['estimated_hours' => null]);

    // 7, 6, 4, 1, 0: the private child of the second issue is left out.
    expect(computedSortOrder($viewer, $project, 'total_estimated_hours'))
        ->toBe([$withVisibleChild->id, $visibleChild->id, $withHiddenChild->id, $grandchild->id, $leaf->id]);
});

test('spent time sorts by the hours the viewer may see on the issue itself, largest first', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project, ['view_issues', 'view_time_entries'], ['time_entries_visibility' => 'own']);
    $other = User::factory()->create();
    $ownHours = computedSortIssue($project);
    $othersHours = computedSortIssue($project);
    $parent = computedSortIssue($project);
    $child = computedSortIssue($project, ['parent_id' => $parent->id]);
    computedSortTime($ownHours, $viewer, 2);
    computedSortTime($othersHours, $other, 50);
    computedSortTime($othersHours, $viewer, 1);
    computedSortTime($child, $viewer, 3);

    // The parent's own spent time is 0: its child's hours are not its own.
    expect(computedSortOrder($viewer, $project, 'spent_hours'))->toBe([$child->id, $ownHours->id, $othersHours->id, $parent->id]);
});

test('total spent time sorts by the visible hours of the issue and its subtasks', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project, ['view_issues', 'view_time_entries'], ['time_entries_visibility' => 'own']);
    $other = User::factory()->create();
    $parent = computedSortIssue($project);
    $child = computedSortIssue($project, ['parent_id' => $parent->id]);
    $grandchild = computedSortIssue($project, ['parent_id' => $child->id]);
    $loner = computedSortIssue($project);
    computedSortTime($parent, $viewer, 1);
    computedSortTime($child, $viewer, 2);
    computedSortTime($grandchild, $viewer, 3);
    computedSortTime($loner, $viewer, 4);
    computedSortTime($loner, $other, 100);

    // 6 (1+2+3), 5 (2+3), 4 (the other user's 100 hours are hidden), 3.
    expect(computedSortOrder($viewer, $project, 'total_spent_hours'))->toBe([$parent->id, $child->id, $loner->id, $grandchild->id])
        ->and(computedSortOrder($viewer, $project, 'total_spent_hours', 2))->toBe([$grandchild->id, $loner->id, $child->id, $parent->id]);
});

test('the parent column keeps each tree together in tree order, trees by root, highest first', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project);
    $firstRoot = computedSortIssue($project);
    $secondRoot = computedSortIssue($project);
    $firstChild = computedSortIssue($project, ['parent_id' => $firstRoot->id]);
    $secondChild = computedSortIssue($project, ['parent_id' => $firstRoot->id]);
    $grandchild = computedSortIssue($project, ['parent_id' => $firstChild->id]);
    $secondRootChild = computedSortIssue($project, ['parent_id' => $secondRoot->id]);

    expect(computedSortOrder($viewer, $project, 'parent_id'))
        ->toBe([$secondRoot->id, $secondRootChild->id, $firstRoot->id, $firstChild->id, $grandchild->id, $secondChild->id])
        ->and(computedSortOrder($viewer, $project, 'parent_id', 2))
        ->toBe([$firstRoot->id, $firstChild->id, $grandchild->id, $secondChild->id, $secondRoot->id, $secondRootChild->id]);
});

test('the last updater sorts by the name of the newest journal the viewer may read', function () {
    Setting::set('user_format', 'firstname_lastname');
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project);
    $alice = User::factory()->create(['firstname' => 'Alice', 'lastname' => 'Zed']);
    $bob = User::factory()->create(['firstname' => 'Bob', 'lastname' => 'Young']);
    $carol = User::factory()->create(['firstname' => 'Carol', 'lastname' => 'Xu']);
    $byCarol = computedSortIssue($project);
    $byBob = computedSortIssue($project);
    $byAliceThenPrivateNote = computedSortIssue($project);
    Journal::create(['issue_id' => $byCarol->id, 'user_id' => $carol->id, 'notes' => 'c']);
    Journal::create(['issue_id' => $byBob->id, 'user_id' => $bob->id, 'notes' => 'b']);
    Journal::create(['issue_id' => $byAliceThenPrivateNote->id, 'user_id' => $alice->id, 'notes' => 'a']);
    Journal::create(['issue_id' => $byAliceThenPrivateNote->id, 'user_id' => $carol->id, 'notes' => 'secret', 'private_notes' => true]);

    expect(computedSortOrder($viewer, $project, 'last_updated_by'))->toBe([$byAliceThenPrivateNote->id, $byBob->id, $byCarol->id])
        ->and(computedSortOrder($viewer, $project, 'last_updated_by', 2))->toBe([$byCarol->id, $byBob->id, $byAliceThenPrivateNote->id]);
});

test('the last updater follows the user name format', function () {
    Setting::set('user_format', 'lastname_firstname');
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project);
    $alice = User::factory()->create(['firstname' => 'Alice', 'lastname' => 'Zed']);
    $bob = User::factory()->create(['firstname' => 'Bob', 'lastname' => 'Young']);
    $byAlice = computedSortIssue($project);
    $byBob = computedSortIssue($project);
    Journal::create(['issue_id' => $byAlice->id, 'user_id' => $alice->id, 'notes' => 'a']);
    Journal::create(['issue_id' => $byBob->id, 'user_id' => $bob->id, 'notes' => 'b']);

    expect(computedSortOrder($viewer, $project, 'last_updated_by'))->toBe([$byBob->id, $byAlice->id]);
});

test('the private flag sorts public issues first', function () {
    $project = Project::factory()->create();
    $viewer = computedSortViewer($project, ['view_issues'], ['issues_visibility' => 'all']);
    $private = computedSortIssue($project, ['is_private' => true]);
    $public = computedSortIssue($project, ['is_private' => false]);

    expect(computedSortOrder($viewer, $project, 'is_private'))->toBe([$public->id, $private->id])
        ->and(computedSortOrder($viewer, $project, 'is_private', 2))->toBe([$private->id, $public->id]);
});
