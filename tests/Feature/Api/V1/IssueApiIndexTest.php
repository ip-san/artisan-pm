<?php

use App\Enums\CustomFieldFormat;
use App\Enums\EnumerationType;
use App\Models\CustomField;
use App\Models\Enumeration;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Member;
use App\Models\Project;
use App\Models\Query;
use App\Models\Role;
use App\Models\TimeEntry;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

function indexApiMember(Project $project, string $visibility = 'all', array $permissions = ['view_issues']): User
{
    $user = User::factory()->create();
    Member::factory()->for($project)->for($user)->create()->roles()->attach(
        Role::factory()->create(['permissions' => $permissions, 'issues_visibility' => $visibility])
    );

    return $user;
}

function indexApiIssue(Project $project, array $attributes = []): Issue
{
    return Issue::factory()->for($project)->create([
        'tracker_id' => Tracker::factory()->create()->id,
        'status_id' => IssueStatus::factory()->create()->id,
        'priority_id' => Enumeration::factory()->create()->id,
        ...$attributes,
    ]);
}

function indexIds($response): array
{
    return collect($response->json('data'))->pluck('id')->all();
}

test('the project index hides private issues from a default-visibility role', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project, 'default');
    $author = User::factory()->create();
    $public = indexApiIssue($project, ['is_private' => false, 'author_id' => $author->id]);
    $private = indexApiIssue($project, ['is_private' => true, 'author_id' => $author->id]);
    $mine = indexApiIssue($project, ['is_private' => true, 'author_id' => $user->id]);
    $assigned = indexApiIssue($project, ['is_private' => true, 'author_id' => $author->id, 'assigned_to_id' => $user->id]);

    Passport::actingAs($user);

    $ids = indexIds($this->getJson("/api/v1/projects/{$project->id}/issues")->assertOk());

    expect($ids)->toContain($public->id, $mine->id, $assigned->id)->not->toContain($private->id);
});

test('the project index shows an own-only role just its own and assigned issues', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project, 'own');
    $other = User::factory()->create();
    $authored = indexApiIssue($project, ['author_id' => $user->id]);
    $assigned = indexApiIssue($project, ['author_id' => $other->id, 'assigned_to_id' => $user->id]);
    $foreign = indexApiIssue($project, ['author_id' => $other->id]);

    Passport::actingAs($user);

    $ids = indexIds($this->getJson("/api/v1/projects/{$project->id}/issues")->assertOk());

    expect($ids)->toContain($authored->id, $assigned->id)->not->toContain($foreign->id);
});

test('the global index lists visible issues across projects and applies each project\'s tier', function () {
    $open = Project::factory()->create();
    $restricted = Project::factory()->create();
    $hidden = Project::factory()->private()->create();
    $user = indexApiMember($open);
    Member::factory()->for($restricted)->for($user)->create()->roles()->attach(
        Role::factory()->create(['permissions' => ['view_issues'], 'issues_visibility' => 'own'])
    );
    $author = User::factory()->create();
    $inOpen = indexApiIssue($open, ['author_id' => $author->id]);
    $mineRestricted = indexApiIssue($restricted, ['author_id' => $user->id]);
    $foreignRestricted = indexApiIssue($restricted, ['author_id' => $author->id]);
    $inHidden = indexApiIssue($hidden, ['author_id' => $author->id]);

    Passport::actingAs($user);

    $ids = indexIds($this->getJson('/api/v1/issues')->assertOk());

    expect($ids)->toContain($inOpen->id, $mineRestricted->id)
        ->not->toContain($foreignRestricted->id)
        ->not->toContain($inHidden->id);
});

test('the global index needs authentication and returns nothing for a user with no visible project', function () {
    $this->getJson('/api/v1/issues')->assertUnauthorized();

    Passport::actingAs(User::factory()->create());
    indexApiIssue(Project::factory()->private()->create());

    expect(indexIds($this->getJson('/api/v1/issues')->assertOk()))->toBe([]);
});

test('index filters narrow the result and ignore malformed values', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $closedStatus = IssueStatus::factory()->create(['is_closed' => true]);
    $tracker = Tracker::factory()->create();
    $openIssue = indexApiIssue($project, ['tracker_id' => $tracker->id, 'assigned_to_id' => $user->id]);
    $closedIssue = indexApiIssue($project, ['status_id' => $closedStatus->id]);
    $unassigned = indexApiIssue($project);

    Passport::actingAs($user);
    $base = "/api/v1/projects/{$project->id}/issues";

    expect(indexIds($this->getJson("{$base}?status_id=closed")))->toBe([$closedIssue->id])
        ->and(indexIds($this->getJson("{$base}?status_id=open")))->not->toContain($closedIssue->id)
        ->and(indexIds($this->getJson("{$base}?status_id={$closedStatus->id}")))->toBe([$closedIssue->id])
        ->and(indexIds($this->getJson("{$base}?tracker_id={$tracker->id}")))->toBe([$openIssue->id])
        ->and(indexIds($this->getJson("{$base}?assigned_to_id=me")))->toBe([$openIssue->id])
        ->and(indexIds($this->getJson("{$base}?assigned_to_id={$user->id}")))->toBe([$openIssue->id])
        ->and(indexIds($this->getJson("{$base}?status_id=*")))->toHaveCount(3)
        ->and(indexIds($this->getJson("{$base}?tracker_id=abc&status_id[]=1")))->toHaveCount(3);

    $this->getJson("{$base}?project_id={$project->id}")->assertOk();
    expect($unassigned->id)->toBeInt();
});

test('project_id narrows the global index and cannot reach a project the caller cannot see', function () {
    $mine = Project::factory()->create();
    $other = Project::factory()->create();
    $secret = Project::factory()->private()->create();
    $user = indexApiMember($mine);
    $inMine = indexApiIssue($mine);
    indexApiIssue($other);
    $inSecret = indexApiIssue($secret);

    Passport::actingAs($user);

    expect(indexIds($this->getJson("/api/v1/issues?project_id={$mine->id}")))->toBe([$inMine->id])
        ->and(indexIds($this->getJson("/api/v1/issues?project_id={$secret->id}")))->not->toContain($inSecret->id);
});

test('sort orders by the requested column and direction and falls back to newest first', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $b = indexApiIssue($project, ['subject' => 'Bravo']);
    $a = indexApiIssue($project, ['subject' => 'Alpha']);
    $c = indexApiIssue($project, ['subject' => 'Charlie']);

    Passport::actingAs($user);
    $base = "/api/v1/projects/{$project->id}/issues";

    expect(indexIds($this->getJson("{$base}?sort=subject")))->toBe([$a->id, $b->id, $c->id])
        ->and(indexIds($this->getJson("{$base}?sort=subject:desc")))->toBe([$c->id, $b->id, $a->id])
        ->and(indexIds($this->getJson("{$base}?sort=bogus;drop:desc")))->toBe([$c->id, $a->id, $b->id])
        ->and(indexIds($this->getJson($base)))->toBe([$c->id, $a->id, $b->id]);
});

test('without status_id the list returns open issues only, as Redmine\'s default filter', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $open = indexApiIssue($project);
    $closed = indexApiIssue($project, ['status_id' => IssueStatus::factory()->closed()->create()->id]);
    Passport::actingAs($user);

    expect(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues")))->toBe([$open->id])
        ->and(indexIds($this->getJson('/api/v1/issues')))->toBe([$open->id])
        ->and($this->getJson("/api/v1/projects/{$project->id}/issues")->json('total_count'))->toBe(1)
        ->and(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?status_id=*")))->toEqualCanonicalizing([$open->id, $closed->id])
        ->and(indexIds($this->getJson('/api/v1/issues?status_id=*')))->toEqualCanonicalizing([$open->id, $closed->id])
        ->and(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?status_id=closed")))->toBe([$closed->id])
        ->and(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?status_id=open")))->toBe([$open->id])
        ->and(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?status_id={$closed->status_id}")))->toBe([$closed->id])
        // Other short filters keep the default status filter, as in Redmine.
        ->and(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?tracker_id={$closed->tracker_id}")))->toBe([]);
});

test('f[] or a saved query replaces the default open filter', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $open = indexApiIssue($project, ['subject' => 'Open one']);
    $closed = indexApiIssue($project, ['subject' => 'Closed one', 'status_id' => IssueStatus::factory()->closed()->create()->id]);
    Passport::actingAs($user);

    expect(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?f[]=subject&op[subject]=~&v[subject][]=one")))->toEqualCanonicalizing([$open->id, $closed->id]);

    $query = Query::create([
        'name' => 'Everything', 'type' => 'issue', 'user_id' => $user->id, 'project_id' => $project->id,
        'visibility' => 'private', 'filters' => [], 'column_names' => ['subject'],
    ]);

    expect(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?query_id={$query->id}")))->toEqualCanonicalizing([$open->id, $closed->id]);
});

test('sort takes up to three comma-separated columns, including associations and custom fields', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $tracker = Tracker::factory()->create();
    $project->trackers()->attach($tracker);
    $points = CustomField::factory()->create(['field_format' => CustomFieldFormat::Int->value, 'is_filter' => true]);
    $points->trackers()->attach($tracker);
    $a = indexApiIssue($project, ['tracker_id' => $tracker->id, 'subject' => 'Alpha', 'done_ratio' => 50]);
    $b = indexApiIssue($project, ['tracker_id' => $tracker->id, 'subject' => 'Beta', 'done_ratio' => 50]);
    $c = indexApiIssue($project, ['tracker_id' => $tracker->id, 'subject' => 'Gamma', 'done_ratio' => 10]);
    $a->setCustomFieldValues([$points->id => '5']);
    $b->setCustomFieldValues([$points->id => '1']);
    $c->setCustomFieldValues([$points->id => '3']);

    Passport::actingAs($user);
    $base = "/api/v1/projects/{$project->id}/issues";

    expect(indexIds($this->getJson("{$base}?sort=done_ratio:desc,subject:desc")))->toBe([$b->id, $a->id, $c->id])
        ->and(indexIds($this->getJson("{$base}?sort=done_ratio,subject")))->toBe([$c->id, $a->id, $b->id])
        ->and(indexIds($this->getJson("{$base}?sort=cf_{$points->id}")))->toBe([$b->id, $c->id, $a->id])
        ->and(indexIds($this->getJson("{$base}?sort=bogus,cf_{$points->id}:desc")))->toBe([$a->id, $c->id, $b->id])
        ->and(indexIds($this->getJson('/api/v1/issues?sort=project,subject:desc')))->toBe([$c->id, $b->id, $a->id]);
});

test('sort and a saved query\'s sort take every column the web list sorts: custom fields that are no filter and the computed columns', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project, permissions: ['view_issues', 'view_time_entries']);
    $points = CustomField::factory()->create(['field_format' => CustomFieldFormat::Int->value, 'is_filter' => false]);
    $a = indexApiIssue($project, ['subject' => 'Alpha', 'estimated_hours' => 2, 'done_ratio' => 0]);
    $b = indexApiIssue($project, ['subject' => 'Beta', 'estimated_hours' => 10, 'done_ratio' => 50]);
    $c = indexApiIssue($project, ['subject' => 'Gamma', 'estimated_hours' => 4, 'done_ratio' => 0]);
    $a->setCustomFieldValues([$points->id => '5'], collect([$points]));
    $b->setCustomFieldValues([$points->id => '1'], collect([$points]));
    $c->setCustomFieldValues([$points->id => '3'], collect([$points]));
    $activity = Enumeration::factory()->create(['type' => EnumerationType::TimeEntryActivity->value]);
    TimeEntry::factory()->create(['project_id' => $project->id, 'issue_id' => $c->id, 'user_id' => $user->id, 'activity_id' => $activity->id, 'hours' => 7]);
    TimeEntry::factory()->create(['project_id' => $project->id, 'issue_id' => $a->id, 'user_id' => $user->id, 'activity_id' => $activity->id, 'hours' => 3]);
    $query = Query::create([
        'name' => 'By points', 'type' => 'issue', 'user_id' => $user->id, 'project_id' => $project->id,
        'visibility' => 'private', 'filters' => [], 'column_names' => ['subject'], 'sort_criteria' => [["cf_{$points->id}", 'desc']],
    ]);

    Passport::actingAs($user);
    $base = "/api/v1/projects/{$project->id}/issues";

    expect(indexIds($this->getJson("{$base}?sort=cf_{$points->id}")))->toBe([$b->id, $c->id, $a->id])
        ->and(indexIds($this->getJson("/api/v1/issues?sort=cf_{$points->id}:desc")))->toBe([$a->id, $c->id, $b->id])
        ->and(indexIds($this->getJson("{$base}?sort=spent_hours:desc")))->toBe([$c->id, $a->id, $b->id])
        ->and(indexIds($this->getJson("{$base}?sort=estimated_remaining_hours")))->toBe([$a->id, $c->id, $b->id])
        ->and(indexIds($this->getJson("{$base}?query_id={$query->id}")))->toBe([$a->id, $c->id, $b->id]);
});

test('sort by the spent time is ignored for a caller who may not view time entries', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $older = indexApiIssue($project);
    $newer = indexApiIssue($project);
    TimeEntry::factory()->create([
        'project_id' => $project->id, 'issue_id' => $older->id, 'user_id' => $user->id, 'hours' => 7,
        'activity_id' => Enumeration::factory()->create(['type' => EnumerationType::TimeEntryActivity->value])->id,
    ]);

    Passport::actingAs($user);

    expect(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?sort=spent_hours:desc")))->toBe([$newer->id, $older->id]);
});

test('sort by a custom field the caller may not see is ignored', function () {
    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $tracker = Tracker::factory()->create();
    $project->trackers()->attach($tracker);
    $secret = CustomField::factory()->create(['field_format' => CustomFieldFormat::Int->value, 'is_filter' => true]);
    $secret->trackers()->attach($tracker);
    $secret->roles()->attach(Role::factory()->create());
    $low = indexApiIssue($project, ['tracker_id' => $tracker->id]);
    $high = indexApiIssue($project, ['tracker_id' => $tracker->id]);
    $low->setCustomFieldValues([$secret->id => '1']);
    $high->setCustomFieldValues([$secret->id => '9']);

    Passport::actingAs($user);

    expect(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?sort=cf_{$secret->id}")))->toBe([$high->id, $low->id])
        ->and(indexIds($this->getJson("/api/v1/projects/{$project->id}/issues?sort=cf_{$secret->id}:desc")))->toBe([$high->id, $low->id]);
});

test('the index includes attachments and relations on request, and nothing show-only', function () {
    Storage::fake('local');

    $project = Project::factory()->create();
    $user = indexApiMember($project);
    $issue = indexApiIssue($project);
    $issue->addMedia(UploadedFile::fake()->create('notes.txt', 10))->toMediaCollection('attachments');

    Passport::actingAs($user);

    $this->getJson("/api/v1/projects/{$project->id}/issues?include=attachments,journals,watchers")
        ->assertOk()
        ->assertJsonPath('data.0.attachments.0.filename', 'notes.txt')
        ->assertJsonMissingPath('data.0.journals')
        ->assertJsonMissingPath('data.0.watchers');

    $this->getJson("/api/v1/projects/{$project->id}/issues")->assertOk()->assertJsonMissingPath('data.0.attachments');
});
