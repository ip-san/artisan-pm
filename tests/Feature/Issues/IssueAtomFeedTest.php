<?php

use App\Enums\CustomFieldFormat;
use App\Enums\EnumerationType;
use App\Models\CustomField;
use App\Models\Enumeration;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Member;
use App\Models\Project;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\Tracker;
use App\Models\User;

function issueAtomMember(Project $project, array $permissions = ['view_issues']): User
{
    $user = User::factory()->create();
    $role = Role::factory()->create(['permissions' => $permissions]);
    $member = Member::factory()->for($project)->for($user)->create();
    $member->roles()->attach($role);

    return $user;
}

function issueAtomStatus(bool $closed = false): IssueStatus
{
    return IssueStatus::factory()->create(['is_closed' => $closed]);
}

test('a member with view_issues can fetch the project issues atom feed, most recently updated first', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    $tracker = Tracker::factory()->create();
    $priority = Enumeration::factory()->create();
    $openStatus = issueAtomStatus();

    $older = Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => $openStatus->id, 'priority_id' => $priority->id,
        'subject' => 'Older issue', 'updated_at' => now()->subDay(),
    ]);
    $newer = Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => $openStatus->id, 'priority_id' => $priority->id,
        'subject' => 'Newer issue', 'updated_at' => now(),
    ]);

    $response = $this->actingAs($user)->get(route('issues.atom', $project));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('application/atom+xml');
    $response->assertSee('<feed', false);
    $response->assertSeeInOrder(["#{$newer->id} Newer issue", "#{$older->id} Older issue"], false);
});

test('the issue atom feed excludes closed issues by default', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    $tracker = Tracker::factory()->create();
    $priority = Enumeration::factory()->create();

    $open = Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => issueAtomStatus()->id, 'priority_id' => $priority->id, 'subject' => 'Open issue',
    ]);
    $closed = Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => issueAtomStatus(closed: true)->id, 'priority_id' => $priority->id, 'subject' => 'Closed issue',
    ]);

    $response = $this->actingAs($user)->get(route('issues.atom', $project));

    $response->assertSee("#{$open->id} Open issue", false);
    $response->assertDontSee("#{$closed->id} Closed issue", false);
});

test('the issue atom feed only shows issues the viewer is allowed to see', function () {
    $project = Project::factory()->create();
    $role = Role::factory()->create(['permissions' => ['view_issues'], 'issues_visibility' => 'own']);
    $user = User::factory()->create();
    Member::factory()->for($project)->for($user)->create()->roles()->attach($role);

    $tracker = Tracker::factory()->create();
    $priority = Enumeration::factory()->create();
    $status = issueAtomStatus();

    $mine = Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => $status->id, 'priority_id' => $priority->id,
        'subject' => 'My issue', 'author_id' => $user->id,
    ]);
    $notMine = Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => $status->id, 'priority_id' => $priority->id,
        'subject' => 'Someone else\'s issue',
    ]);

    $response = $this->actingAs($user)->get(route('issues.atom', $project));

    $response->assertSee("#{$mine->id} My issue", false);
    $response->assertDontSee("#{$notMine->id}", false);
});

test('a member without view_issues cannot fetch the project issues atom feed', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project, []);

    $this->actingAs($user)->get(route('issues.atom', $project))->assertForbidden();
});

function issueAtomIssue(Project $project, array $attributes = []): Issue
{
    return Issue::factory()->for($project)->create([
        'tracker_id' => Tracker::factory()->create()->id,
        'status_id' => issueAtomStatus()->id,
        'priority_id' => Enumeration::factory()->create()->id,
        ...$attributes,
    ]);
}

test('the issue atom feed honours statusFilter', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    $open = issueAtomIssue($project, ['subject' => 'Still open']);
    $closed = issueAtomIssue($project, ['subject' => 'Already done', 'status_id' => issueAtomStatus(closed: true)->id]);

    $closedOnly = $this->actingAs($user)->get(route('issues.atom', [$project, 'statusFilter' => 'closed']));
    $all = $this->actingAs($user)->get(route('issues.atom', [$project, 'statusFilter' => 'all']));

    $closedOnly->assertSee('Already done', false)->assertDontSee('Still open', false);
    $all->assertSee('Already done', false)->assertSee('Still open', false);
});

test('the issue atom feed applies the list filters from the query string', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    $wanted = issueAtomIssue($project, ['subject' => 'Assigned to me', 'assigned_to_id' => $user->id]);
    $other = issueAtomIssue($project, ['subject' => 'Assigned elsewhere', 'assigned_to_id' => null]);

    $this->actingAs($user)
        ->get(route('issues.atom', [$project, 'activeFilterKeys' => ['assigned_to_id'], 'filterOperators' => ['assigned_to_id' => 'in'], 'filterValues' => ['assigned_to_id' => [(string) $user->id]]]))
        ->assertOk()
        ->assertSee('Assigned to me', false)
        ->assertDontSee('Assigned elsewhere', false);
});

test('the sort decides which issues make the feed cap and the entries are then shown newest first', function () {
    Setting::set('feeds_limit', 2);
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    issueAtomIssue($project, ['subject' => 'Alpha', 'updated_at' => now()->subDays(3)]);
    issueAtomIssue($project, ['subject' => 'Bravo', 'updated_at' => now()->subDays(1)]);
    issueAtomIssue($project, ['subject' => 'Charlie', 'updated_at' => now()->subDays(2)]);

    $response = $this->actingAs($user)->get(route('issues.atom', [$project, 'sortKey' => 'subject', 'sortDirection' => 'asc']));

    $response->assertSee('Alpha', false)->assertSee('Bravo', false)->assertDontSee('Charlie', false);
    $response->assertSeeInOrder(['Bravo', 'Alpha'], false);
});

test('malformed filter parameters are ignored instead of failing', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    issueAtomIssue($project, ['subject' => 'Survivor']);

    $this->actingAs($user)
        ->get(route('issues.atom', [$project]).'?activeFilterKeys=oops&filterOperators[status_id][]=x&filterValues=1&sortKey[]=a&sortDirection[]=b&statusFilter[]=z')
        ->assertOk();

    $this->actingAs($user)
        ->get(route('issues.atom', [$project, 'activeFilterKeys' => ['no_such_field'], 'filterOperators' => ['no_such_field' => '='], 'sortKey' => 'no_such_field']))
        ->assertOk()
        ->assertSee('Survivor', false);
});

test('filters cannot reveal issues the viewer is not allowed to see', function () {
    $project = Project::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($project)->for($user)->create()->roles()->attach(
        Role::factory()->create(['permissions' => ['view_issues'], 'issues_visibility' => 'default'])
    );
    $author = User::factory()->create();
    issueAtomIssue($project, ['subject' => 'Secret', 'is_private' => true, 'author_id' => $author->id]);

    $this->actingAs($user)
        ->get(route('issues.atom', [$project, 'statusFilter' => 'all']))
        ->assertOk()
        ->assertDontSee('Secret', false);
});

test('the atom link on the issue list carries the current filters and sort', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);

    $component = Livewire\Livewire::actingAs($user)
        ->withQueryParams([
            'statusFilter' => 'all',
            'activeFilterKeys' => ['status_id'],
            'filterOperators' => ['status_id' => 'in'],
            'filterValues' => ['status_id' => ['3']],
            'sortKey' => 'subject',
            'sortDirection' => 'desc',
        ])
        ->test('issues.index', ['project' => $project]);

    $url = $component->instance()->atomUrl;
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray([
        'statusFilter' => 'all',
        'activeFilterKeys' => ['status_id'],
        'filterOperators' => ['status_id' => 'in'],
        'filterValues' => ['status_id' => ['3']],
        'sortKey' => 'subject',
        'sortDirection' => 'desc',
    ]);
});

test('the cross-project issue feed lists only the issues the reader may see, across projects', function () {
    $mine = Project::factory()->create(['name' => 'Mine']);
    $other = Project::factory()->create(['name' => 'Other', 'is_public' => false]);
    $second = Project::factory()->create(['name' => 'Second']);
    $user = issueAtomMember($mine);
    Member::factory()->for($second)->for($user)->create()->roles()->attach(Role::factory()->create(['permissions' => ['view_issues'], 'issues_visibility' => 'own']));
    $make = fn (Project $project, string $subject, array $attributes = []) => Issue::factory()->for($project)->create([
        'tracker_id' => Tracker::factory()->create()->id, 'status_id' => issueAtomStatus()->id, 'priority_id' => Enumeration::factory()->create()->id,
        'subject' => $subject, ...$attributes,
    ]);
    $make($mine, 'Mine visible');
    $make($second, 'Second own', ['author_id' => $user->id]);
    $make($second, 'Second someone else');
    $make($other, 'Other hidden');
    $make($second, 'Second private own', ['author_id' => $user->id, 'is_private' => true]);
    $make($second, 'Second private other', ['is_private' => true]);

    $response = $this->actingAs($user)->get(route('issues.global-atom'))->assertOk();

    $response->assertSee('Mine visible')->assertSee('Second own')
        ->assertDontSee('Second someone else')->assertDontSee('Other hidden')->assertSee('Second private own')->assertDontSee('Second private other');
});

test('the cross-project issue feed honours the list filters and is linked from the cross-project list', function () {
    $project = Project::factory()->create();
    $user = issueAtomMember($project);
    $tracker = Tracker::factory()->create();
    $make = fn (string $subject) => Issue::factory()->for($project)->create([
        'tracker_id' => $tracker->id, 'status_id' => issueAtomStatus()->id, 'priority_id' => Enumeration::factory()->create()->id, 'subject' => $subject,
    ]);
    $make('Alpha subject');
    $make('Beta subject');

    $this->actingAs($user)->get(route('issues.global-atom', ['activeFilterKeys' => ['subject'], 'filterOperators' => ['subject' => '~'], 'filterValues' => ['subject' => ['Alpha']]]))
        ->assertOk()->assertSee('Alpha subject')->assertDontSee('Beta subject');

    Livewire\Livewire::actingAs($user)->test('issues.index')->assertSee(route('issues.global-atom'), false);
});

test('the cross-project issue feed needs a login or atom key when login is required', function () {
    Setting::set('login_required', true);

    $this->get(route('issues.global-atom'))->assertRedirect(route('login'));
});

test('the global issue list, its exports and its feed need view_issues through some role', function () {
    $outsider = issueAtomMember(Project::factory()->create(), ['view_project']);

    $this->actingAs($outsider)->get(route('issues.global-index'))->assertForbidden();
    $this->actingAs($outsider)->get(route('issues.global-atom'))->assertForbidden();

    $member = issueAtomMember(Project::factory()->create());
    $csv = Livewire::actingAs($member)->test('issues.index')->assertOk();
    $pdf = Livewire::actingAs($member)->test('issues.index');

    Member::query()->where('user_id', $member->id)->delete();

    $csv->call('exportCsv')->assertForbidden();
    $pdf->call('exportPdf')->assertForbidden();
});

test('the feed sorts by the columns the list sorts though they are no filter: a custom field, the issue number and the spent time', function () {
    Setting::set('feeds_limit', 2);
    $project = Project::factory()->create();
    $user = issueAtomMember($project, ['view_issues', 'view_time_entries']);
    $points = CustomField::factory()->create(['field_format' => CustomFieldFormat::Int->value, 'is_filter' => false]);
    $alpha = issueAtomIssue($project, ['subject' => 'Alpha', 'updated_at' => now()->subDays(3)]);
    $bravo = issueAtomIssue($project, ['subject' => 'Bravo', 'updated_at' => now()->subDays(1)]);
    $charlie = issueAtomIssue($project, ['subject' => 'Charlie', 'updated_at' => now()->subDays(2)]);
    $alpha->setCustomFieldValues([$points->id => '9'], collect([$points]));
    $bravo->setCustomFieldValues([$points->id => '1'], collect([$points]));
    $charlie->setCustomFieldValues([$points->id => '5'], collect([$points]));
    TimeEntry::factory()->create([
        'project_id' => $project->id, 'issue_id' => $alpha->id, 'user_id' => $user->id, 'hours' => 8,
        'activity_id' => Enumeration::factory()->create(['type' => EnumerationType::TimeEntryActivity->value])->id,
    ]);

    $this->actingAs($user)->get(route('issues.atom', [$project, 'statusFilter' => 'all', 'sortKey' => "cf_{$points->id}", 'sortDirection' => 'asc']))
        ->assertSee('Bravo', false)->assertSee('Charlie', false)->assertDontSee('Alpha', false);

    $this->actingAs($user)->get(route('issues.atom', [$project, 'statusFilter' => 'all', 'sortKey' => 'id', 'sortDirection' => 'asc']))
        ->assertSee('Alpha', false)->assertSee('Bravo', false)->assertDontSee('Charlie', false);

    $this->actingAs($user)->get(route('issues.atom', [$project, 'statusFilter' => 'all', 'sortKey' => 'spent_hours', 'sortDirection' => 'desc', 'sortKey2' => 'subject', 'sortDirection2' => 'desc']))
        ->assertSee('Alpha', false)->assertSee('Charlie', false)->assertDontSee('Bravo', false);

    $this->actingAs($user)->get(route('issues.global-atom', ['statusFilter' => 'all', 'sortKey' => "cf_{$points->id}", 'sortDirection' => 'desc']))
        ->assertSee('Alpha', false)->assertSee('Charlie', false)->assertDontSee('Bravo', false);
});

test('without a sort the newest issues make the feed cap, however recently others were updated', function () {
    Setting::set('feeds_limit', '1');
    $project = Project::factory()->create(['is_public' => true]);
    $user = issueAtomMember($project);
    issueAtomIssue($project, ['subject' => 'Old but touched', 'updated_at' => now()]);
    issueAtomIssue($project, ['subject' => 'Newest issue', 'updated_at' => now()->subWeek()]);

    $this->actingAs($user)->get(route('issues.atom', $project))
        ->assertOk()->assertSee('Newest issue')->assertDontSee('Old but touched');
});
