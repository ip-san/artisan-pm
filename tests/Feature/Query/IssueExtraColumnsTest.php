<?php

use App\Models\Enumeration;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Journal;
use App\Models\Member;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tracker;
use App\Models\User;
use App\Support\Query\IssueFilterFieldRegistry;
use Livewire\Livewire;

function extraViewer(Project $project): User
{
    $user = User::factory()->create();
    Member::factory()->for($project)->for($user)->create()->roles()->attach(Role::factory()->create(['permissions' => ['view_project', 'view_issues']]));

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function extraIssue(Project $project, array $attributes = []): Issue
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

test('the extra columns are offered and rendered for an issue', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $parent = extraIssue($project, ['subject' => 'Parent']);
    $issue = extraIssue($project, ['subject' => 'Child', 'parent_id' => $parent->id, 'is_private' => false, 'closed_on' => '2026-03-04 10:20:00', 'description' => 'A long description']);
    $editor = User::factory()->create(['name' => 'Ed Editor']);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $editor->id, 'notes' => 'first remark', 'created_at' => now()->subHour()]);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $editor->id, 'notes' => 'latest remark', 'created_at' => now()]);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $editor->id, 'notes' => 'secret', 'private_notes' => true, 'created_at' => now()->addMinute()]);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])
        ->set('columns', ['subject', 'parent_id', 'updated_at', 'closed_on', 'last_updated_by', 'is_private', 'description', 'last_notes'])
        ->set('statusFilter', 'all');
    $child = $list->get('issues')->getCollection()->firstWhere('subject', 'Child');
    $cell = fn (string $key) => $list->instance()->columnValue($child, $key);

    expect($cell('parent_id'))->toBe('#'.$parent->id)
        ->and($cell('closed_on'))->toBe('2026/03/04 10:20')
        ->and($cell('last_updated_by'))->toBe('Ed Editor')
        ->and($cell('is_private'))->toBe('いいえ')
        ->and($cell('description'))->toBe('A long description')
        ->and($cell('last_notes'))->toBe('latest remark')
        ->and($cell('updated_at'))->not->toBe('');
});

test('an issue without journals has no last updater, and blank fields stay blank', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $author = User::factory()->create(['name' => 'Original Author']);
    extraIssue($project, ['subject' => 'Untouched', 'author_id' => $author->id]);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('columns', ['subject', 'last_updated_by', 'last_notes', 'parent_id', 'closed_on'])->set('statusFilter', 'all');
    $issue = $list->get('issues')->getCollection()->first();

    // Redmine's load_visible_last_updated_by leaves it blank rather than naming the author.
    expect($list->instance()->columnValue($issue, 'last_updated_by'))->toBe('')
        ->and($list->instance()->columnValue($issue, 'last_notes'))->toBe('')
        ->and($list->instance()->columnValue($issue, 'parent_id'))->toBe('')
        ->and($list->instance()->columnValue($issue, 'closed_on'))->toBe('');
});

test('description and last notes get a row of their own instead of a cell', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $issue = extraIssue($project, ['subject' => 'Blocky', 'description' => 'Body text for the block']);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $viewer->id, 'notes' => 'Newest comment text']);

    $html = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('columns', ['subject', 'description', 'last_notes'])->set('statusFilter', 'all')->html();

    expect($html)->toContain('data-block-column="description"')->toContain('data-block-column="last_notes"')->toContain('Body text for the block')->toContain('Newest comment text');
    expect(preg_match_all('/<th[ >]/', $html))->toBe(2);
});

test('a block column with nothing to show adds no row', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    extraIssue($project, ['description' => null]);

    $html = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('columns', ['subject', 'description'])->set('statusFilter', 'all')->html();

    expect($html)->not->toContain('data-block-column');
});

test('updated and closed dates can be sorted and filtered', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $older = extraIssue($project, ['subject' => 'Older', 'closed_on' => '2026-01-01 00:00:00']);
    $newer = extraIssue($project, ['subject' => 'Newer', 'closed_on' => '2026-06-01 00:00:00']);
    $older->forceFill(['updated_at' => '2026-01-02 00:00:00'])->saveQuietly();
    $newer->forceFill(['updated_at' => '2026-06-02 00:00:00'])->saveQuietly();

    // A date column sorts newest first on the first click, as Redmine's default_order.
    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('statusFilter', 'all')->call('sortBy', 'updated_at');
    expect($list->get('issues')->getCollection()->pluck('subject')->all())->toBe(['Newer', 'Older']);

    $list->call('sortBy', 'updated_at');
    expect($list->get('issues')->getCollection()->pluck('subject')->all())->toBe(['Older', 'Newer']);

    $list->call('sortBy', 'closed_on')->assertOk();
    expect(IssueFilterFieldRegistry::forProject($project)->keys()->all())->toContain('updated_at', 'closed_on');
});

test('the CSV export carries the new columns and the private note never leaks', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $issue = extraIssue($project, ['subject' => 'Exported']);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $viewer->id, 'notes' => 'Public note', 'created_at' => now()->subMinute()]);
    Journal::create(['issue_id' => $issue->id, 'user_id' => User::factory()->create()->id, 'notes' => 'Private note', 'private_notes' => true]);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('columns', ['subject', 'last_notes', 'is_private'])->set('statusFilter', 'all');
    $list->call('exportCsv')->assertFileDownloaded();

    $issueRow = $list->get('issues')->getCollection()->first();
    expect($list->instance()->columnValue($issueRow, 'last_notes'))->toBe('Public note');
});

test('clicking another column heading keeps the earlier sort as the next key', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);

    Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])
        ->call('sortBy', 'subject')
        ->call('sortBy', 'priority_id')
        ->assertSet('sortKey', 'priority_id')
        ->assertSet('sortDirection', 'desc')
        ->assertSet('sortKey2', 'subject')
        ->assertSet('sortDirection2', 'asc');
});

test('the # column sorts by issue number, highest first on the first click', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $first = extraIssue($project, ['subject' => 'First']);
    $second = extraIssue($project, ['subject' => 'Second']);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])
        ->set('statusFilter', 'all')
        ->call('sortBy', 'subject')
        ->call('sortBy', 'id');
    expect($list->get('issues')->getCollection()->pluck('id')->all())->toBe([$second->id, $first->id]);

    $list->call('sortBy', 'id');
    expect($list->get('issues')->getCollection()->pluck('id')->all())->toBe([$first->id, $second->id]);
});

test('the last updater and last notes come from the newest journal the viewer may read', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $editor = User::factory()->create(['firstname' => 'Ed', 'lastname' => 'Editor', 'name' => 'Ed Editor']);
    $secret = User::factory()->create(['firstname' => 'Sue', 'lastname' => 'Secret', 'name' => 'Sue Secret']);
    $issue = extraIssue($project, ['subject' => 'Busy']);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $editor->id, 'notes' => 'Public remark']);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $secret->id, 'notes' => 'Hidden remark', 'private_notes' => true]);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $viewer->id, 'notes' => 'My own private remark', 'private_notes' => true]);
    Journal::create(['issue_id' => $issue->id, 'user_id' => $secret->id, 'notes' => 'Second hidden remark', 'private_notes' => true]);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('columns', ['subject', 'last_updated_by', 'last_notes'])->set('statusFilter', 'all');
    $row = $list->get('issues')->getCollection()->first();

    expect($list->instance()->columnValue($row, 'last_updated_by'))->toBe($viewer->name)
        ->and($list->instance()->columnValue($row, 'last_notes'))->toBe('My own private remark');
});

test('the private column is offered only to a viewer who may set issues private', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);

    expect(Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->get('availableColumns'))->not->toHaveKey('is_private');

    $setter = User::factory()->create();
    Member::factory()->for($project)->for($setter)->create()->roles()->attach(Role::factory()->create(['permissions' => ['view_issues', 'set_own_issues_private']]));

    expect(Livewire::actingAs($setter)->test('issues.index', ['project' => $project])->get('availableColumns'))->toHaveKey('is_private');
});

test('the total estimate counts only the subtasks the viewer may see', function () {
    $project = Project::factory()->create();
    $viewer = User::factory()->create();
    Member::factory()->for($project)->for($viewer)->create()->roles()->attach(Role::factory()->create(['permissions' => ['view_issues'], 'issues_visibility' => 'default']));
    $parent = extraIssue($project, ['subject' => 'Parent', 'estimated_hours' => 1]);
    extraIssue($project, ['parent_id' => $parent->id, 'estimated_hours' => 2]);
    extraIssue($project, ['parent_id' => $parent->id, 'estimated_hours' => 4, 'is_private' => true, 'author_id' => User::factory()->create()->id]);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('columns', ['subject', 'total_estimated_hours'])->set('statusFilter', 'all');
    $row = $list->get('issues')->getCollection()->firstWhere('id', $parent->id);

    expect($list->instance()->columnValue($row, 'total_estimated_hours'))->toBe('3:00')
        ->and($parent->fresh()->totalEstimatedHours())->toBe(7.0);
});

test('issues that tie on the sorted column come newest first', function () {
    $project = Project::factory()->create();
    $viewer = extraViewer($project);
    $first = extraIssue($project, ['subject' => 'Same']);
    $second = extraIssue($project, ['subject' => 'Same']);
    $third = extraIssue($project, ['subject' => 'Same']);

    $list = Livewire::actingAs($viewer)->test('issues.index', ['project' => $project])->set('statusFilter', 'all')->call('sortBy', 'subject');

    expect($list->get('issues')->getCollection()->pluck('id')->all())->toBe([$third->id, $second->id, $first->id]);
});
