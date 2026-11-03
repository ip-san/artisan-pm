<?php

use App\Models\CustomField;
use App\Models\Issue;
use App\Models\Member;
use App\Models\Project;
use App\Models\Query as SavedQuery;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\Version;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * The time entry list's column sorting, after Redmine's TimeEntryQuery
 * (time_entry_query.rb): each column's :sortable statement, the default
 * spent_on order, the group column first and time_entries.id as the last
 * tiebreak (results_scope).
 */
function sortListMember(Project ...$projects): User
{
    $user = User::factory()->create();
    $role = Role::factory()->create(['permissions' => ['view_project', 'view_time_entries', 'view_issues']]);

    foreach ($projects as $project) {
        Member::factory()->for($project)->for($user)->create()->roles()->attach($role);
    }

    return $user;
}

/**
 * @return array<int, int>
 */
function sortListIds(Testable $list): array
{
    return $list->get('timeEntries')->getCollection()->pluck('id')->all();
}

function sortList(User $viewer, Project $project, ?string $sortKey, string $direction = 'asc', array $columns = ['spent_on', 'hours']): Testable
{
    return Livewire::actingAs($viewer)->test('time-entries.index', ['project' => $project])
        ->set('columns', $columns)->set('sortKey', $sortKey)->set('sortDirection', $direction);
}

test('with no sort the list orders by date, then creation time, newest first, then by id', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $earlier = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-02', 'created_at' => '2026-03-02 09:00:00']);
    $later = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-02', 'created_at' => '2026-03-02 10:00:00']);
    $twin = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-01', 'created_at' => '2026-03-01 09:00:00']);
    $twinB = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-01', 'created_at' => '2026-03-01 09:00:00']);
    // Rewriting the row moves it to the end of PostgreSQL's heap.
    $twin->update(['comments' => 'moved']);

    // A saved query with no sort criteria leaves the list unsorted.
    $saved = SavedQuery::create([
        'name' => 'No sort', 'type' => 'time_entry', 'user_id' => $viewer->id, 'project_id' => $project->id,
        'visibility' => 'private', 'filters' => [], 'column_names' => ['spent_on', 'hours'], 'sort_criteria' => [], 'group_by' => null,
    ]);
    $list = Livewire::actingAs($viewer)->test('time-entries.index', ['project' => $project])->call('loadQuery', $saved->id);
    expect($list->get('sortKey'))->toBeNull();
    expect(sortListIds($list))->toBe([$later->id, $earlier->id, $twin->id, $twinB->id]);
});

test('the date column sorts by the date, then the creation time, in the same direction', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $later = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-02', 'created_at' => '2026-03-02 10:00:00']);
    $earlier = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-02', 'created_at' => '2026-03-02 09:00:00']);
    $before = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-01', 'created_at' => '2026-03-03 09:00:00']);

    expect(sortListIds(sortList($viewer, $project, 'spent_on', 'asc')))->toBe([$before->id, $earlier->id, $later->id])
        ->and(sortListIds(sortList($viewer, $project, 'spent_on', 'desc')))->toBe([$later->id, $earlier->id, $before->id]);
});

test('equal values fall back to the entry id, ascending', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $first = TimeEntry::factory()->for($project)->create(['hours' => 2]);
    $second = TimeEntry::factory()->for($project)->create(['hours' => 2]);
    $first->update(['comments' => 'moved']);

    expect(sortListIds(sortList($viewer, $project, 'hours', 'asc')))->toBe([$first->id, $second->id])
        ->and(sortListIds(sortList($viewer, $project, 'hours', 'desc')))->toBe([$first->id, $second->id]);
});

test('the issue column sorts by the issue number', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $older = Issue::factory()->for($project)->create();
    $newer = Issue::factory()->for($project)->create();
    $onNewer = TimeEntry::factory()->for($project)->create(['issue_id' => $newer->id, 'spent_on' => '2026-03-01']);
    $onOlder = TimeEntry::factory()->for($project)->create(['issue_id' => $older->id, 'spent_on' => '2026-03-02']);

    expect(sortListIds(sortList($viewer, $project, 'issue_id', 'asc')))->toBe([$onOlder->id, $onNewer->id])
        ->and(sortListIds(sortList($viewer, $project, 'issue_id', 'desc')))->toBe([$onNewer->id, $onOlder->id]);
});

test('the week column sorts by the calendar year, then the week number', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    // Redmine's tyear/tweek: 2024-12-31 is week 1 of 2024, 2025-12-29 week 1 of 2025.
    $secondWeek = TimeEntry::factory()->for($project)->create(['spent_on' => '2025-01-06']);
    $yearEnd = TimeEntry::factory()->for($project)->create(['spent_on' => '2025-12-29']);
    $lastYear = TimeEntry::factory()->for($project)->create(['spent_on' => '2024-12-31']);

    expect(sortListIds(sortList($viewer, $project, 'tweek', 'asc')))->toBe([$lastYear->id, $yearEnd->id, $secondWeek->id])
        ->and(sortListIds(sortList($viewer, $project, 'tweek', 'desc')))->toBe([$secondWeek->id, $yearEnd->id, $lastYear->id]);
});

test('the project column sorts by project name on a project list with subprojects', function () {
    Setting::set('display_subprojects_issues', true);
    $parent = Project::factory()->create(['name' => 'Zulu parent']);
    $child = Project::factory()->create(['name' => 'Alpha child', 'parent_id' => $parent->id]);
    $parent = $parent->fresh();
    $viewer = sortListMember($parent, $child);
    $onParent = TimeEntry::factory()->for($parent)->create(['spent_on' => '2026-03-01']);
    $onChild = TimeEntry::factory()->for($child)->create(['spent_on' => '2026-03-02']);

    expect(sortListIds(sortList($viewer, $parent, 'project_id', 'asc')))->toBe([$onChild->id, $onParent->id])
        ->and(sortListIds(sortList($viewer, $parent, 'project_id', 'desc')))->toBe([$onParent->id, $onChild->id]);
});

test('the comments column is not sortable', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $first = TimeEntry::factory()->for($project)->create(['comments' => 'Zulu']);
    $second = TimeEntry::factory()->for($project)->create(['comments' => 'Alpha']);
    $first->update(['hours' => 3]);

    $list = sortList($viewer, $project, 'spent_on', 'desc', ['spent_on', 'comments', 'hours'])
        ->assertSeeHtml("sortBy('spent_on')")
        ->assertDontSeeHtml("sortBy('comments')");

    // A sort key Redmine has no statement for orders by the id alone.
    expect(sortListIds($list->set('sortKey', 'comments')->set('sortDirection', 'asc')))->toBe([$first->id, $second->id]);

    $list->set('sortKey', 'spent_on')->set('sortDirection', 'desc')->call('sortBy', 'comments');
    expect($list->get('sortKey'))->toBe('spent_on')->and($list->get('sortDirection'))->toBe('desc');
});

test('the issue and project custom field columns are not sortable', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $issueField = CustomField::factory()->create(['customized_type' => 'issue']);
    $projectField = CustomField::factory()->create(['customized_type' => 'project']);
    $entryField = CustomField::factory()->create(['customized_type' => 'time_entry']);
    $columns = ['spent_on', "issue_cf_{$issueField->id}", "project_cf_{$projectField->id}", "cf_{$entryField->id}"];

    sortList($viewer, $project, 'spent_on', 'desc', $columns)
        ->assertDontSeeHtml("sortBy('issue_cf_{$issueField->id}')")
        ->assertDontSeeHtml("sortBy('project_cf_{$projectField->id}')")
        ->assertSeeHtml("sortBy('cf_{$entryField->id}')");
});

test('the parent task column sorts by the issue tree: roots in the chosen direction, each tree top-down', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $rootA = Issue::factory()->for($project)->create();
    $rootB = Issue::factory()->for($project)->create();
    $childA = Issue::factory()->for($project)->create(['parent_id' => $rootA->id]);
    $onChildA = TimeEntry::factory()->for($project)->create(['issue_id' => $childA->id]);
    $onRootB = TimeEntry::factory()->for($project)->create(['issue_id' => $rootB->id]);
    $onRootA = TimeEntry::factory()->for($project)->create(['issue_id' => $rootA->id]);
    $noIssue = TimeEntry::factory()->for($project)->create(['issue_id' => null]);

    expect(sortListIds(sortList($viewer, $project, 'issue_parent', 'desc', ['spent_on', 'issue_parent'])))->toBe([$onRootB->id, $onRootA->id, $onChildA->id, $noIssue->id])
        ->and(sortListIds(sortList($viewer, $project, 'issue_parent', 'asc', ['spent_on', 'issue_parent'])))->toBe([$noIssue->id, $onRootA->id, $onChildA->id, $onRootB->id]);

    $list = sortList($viewer, $project, 'spent_on', 'desc', ['spent_on', 'issue_parent'])->call('sortBy', 'issue_parent');
    expect($list->get('sortDirection'))->toBe('desc');
});

test('the target version column sorts as Redmine orders versions: dated first by date, then by name', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $undated = Version::factory()->for($project)->create(['name' => 'Alpha', 'due_date' => null]);
    $dated = Version::factory()->for($project)->create(['name' => 'Zulu', 'due_date' => '2026-06-01']);
    $onUndated = TimeEntry::factory()->for($project)->create(['issue_id' => Issue::factory()->for($project)->create(['fixed_version_id' => $undated->id])->id]);
    $onDated = TimeEntry::factory()->for($project)->create(['issue_id' => Issue::factory()->for($project)->create(['fixed_version_id' => $dated->id])->id]);

    expect(sortListIds(sortList($viewer, $project, 'issue_fixed_version', 'asc', ['spent_on', 'issue_fixed_version'])))->toBe([$onDated->id, $onUndated->id])
        ->and(sortListIds(sortList($viewer, $project, 'issue_fixed_version', 'desc', ['spent_on', 'issue_fixed_version'])))->toBe([$onUndated->id, $onDated->id]);
});

test('a grouped list orders by the group column first, then by the sort', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $amy = User::factory()->create(['firstname' => 'Amy', 'lastname' => 'Adams']);
    $zed = User::factory()->create(['firstname' => 'Zed', 'lastname' => 'Young']);
    $zedSmall = TimeEntry::factory()->for($project)->create(['user_id' => $zed->id, 'hours' => 1]);
    $amyMiddle = TimeEntry::factory()->for($project)->create(['user_id' => $amy->id, 'hours' => 2]);
    $zedLarge = TimeEntry::factory()->for($project)->create(['user_id' => $zed->id, 'hours' => 3]);

    $list = sortList($viewer, $project, 'hours', 'desc')->set('groupBy', 'user_id');
    expect(sortListIds($list))->toBe([$amyMiddle->id, $zedLarge->id, $zedSmall->id]);

    // The group column sorted itself takes the sort's direction.
    expect(sortListIds($list->set('sortKey', 'user_id')->set('sortDirection', 'desc')))->toBe([$zedSmall->id, $zedLarge->id, $amyMiddle->id]);
});

test('the global list sorts and breaks ties the same way', function () {
    $project = Project::factory()->create();
    $viewer = sortListMember($project);
    $earlier = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-02', 'created_at' => '2026-03-02 09:00:00']);
    $later = TimeEntry::factory()->for($project)->create(['spent_on' => '2026-03-02', 'created_at' => '2026-03-02 10:00:00']);
    $earlier->update(['comments' => 'moved']);

    $list = Livewire::actingAs($viewer)->test('time-entries.global-index')->set('columns', ['spent_on', 'comments', 'issue_id']);
    expect(sortListIds($list))->toBe([$later->id, $earlier->id]);
    $list->assertDontSeeHtml("sortBy('comments')")->assertSeeHtml("sortBy('issue_id')");
});
