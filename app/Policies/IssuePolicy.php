<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\WorkflowService;
use App\Support\Authorization\AuthorizationService;

final class IssuePolicy
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly WorkflowService $workflow,
    ) {}

    public function viewAny(?User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'view_issues', $project);
    }

    /**
     * The cross-project issue list (/issues): Redmine's
     * find_optional_project runs authorize_global, so it needs view_issues
     * through some role of the viewer's.
     */
    public function viewAnyGlobally(?User $user): bool
    {
        return $this->authorization->canGlobally($user, 'view_issues');
    }

    /**
     * Redmine's Issue#visible?: a role holding view_issues whose visibility
     * tier and tracker limits match the issue (Issue::isVisibleTo()).
     */
    public function view(?User $user, Issue $issue): bool
    {
        return $issue->isVisibleTo($user);
    }

    public function import(User $user, Project $project): bool
    {
        return $this->create($user, $project) && $this->authorization->can($user, 'import_issues', $project);
    }

    /**
     * Whether the private flag is offered on a new issue, or in general: the
     * creator is the author, so holding either set_issues_private or
     * set_own_issues_private is enough. For an existing issue see
     * setPrivateOn().
     */
    public function setPrivate(User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'set_issues_private', $project)
            || $this->authorization->can($user, 'set_own_issues_private', $project);
    }

    /**
     * Redmine's Issue#safe_attributes is_private rule: set_issues_private for
     * any issue, set_own_issues_private for one you authored.
     */
    public function setPrivateOn(User $user, Issue $issue): bool
    {
        $project = $this->projectOf($issue);

        return $this->authorization->can($user, 'set_issues_private', $project)
            || ($issue->author_id === $user->id && $this->authorization->can($user, 'set_own_issues_private', $project));
    }

    /**
     * Redmine's manage_subtasks: setting or changing an issue's parent.
     */
    public function manageSubtasks(User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'manage_subtasks', $project);
    }

    /**
     * add_issues on the project; when the user's roles limit add_issues to
     * some trackers, one of them must be enabled in the project (Redmine
     * offers "new issue" only when Issue.allowed_target_trackers is not
     * empty).
     */
    public function create(User $user, Project $project): bool
    {
        if (! $this->authorization->can($user, 'add_issues', $project)) {
            return false;
        }

        return $this->authorization->allowedTrackerIds($user, $project, 'add_issues') === null
            || Issue::allowedTargetTrackers($project, $user)->isNotEmpty();
    }

    /**
     * Redmine's Issue#attributes_editable?: edit_issues for any issue, or
     * edit_own_issues for one you authored — each on the issue's tracker
     * (user_tracker_permission?).
     */
    public function update(User $user, Issue $issue): bool
    {
        $project = $this->projectOf($issue);

        return $this->authorization->canOnTracker($user, 'edit_issues', $project, (int) $issue->tracker_id)
            || ($issue->author_id === $user->id && $this->authorization->canOnTracker($user, 'edit_own_issues', $project, (int) $issue->tracker_id));
    }

    /**
     * Redmine's Issue#notes_addable?: add_issue_notes on the issue's
     * tracker, with or without the right to change its fields.
     */
    public function addNotes(User $user, Issue $issue): bool
    {
        return $this->authorization->canOnTracker($user, 'add_issue_notes', $this->projectOf($issue), (int) $issue->tracker_id);
    }

    /**
     * Redmine's Issue#deletable?: delete_issues on the issue's tracker.
     */
    public function delete(User $user, Issue $issue): bool
    {
        return $this->authorization->canOnTracker($user, 'delete_issues', $this->projectOf($issue), (int) $issue->tracker_id);
    }

    public function watch(User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'add_issue_watchers', $this->projectOf($issue))
            || $this->authorization->can($user, 'view_issues', $this->projectOf($issue));
    }

    /**
     * Redmine's view_issue_watchers: seeing who watches the issue.
     */
    public function viewWatchers(?User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'view_issue_watchers', $this->projectOf($issue));
    }

    /**
     * Adding *other* users as watchers — distinct from watch(), which lets
     * anyone with view access toggle their own watch state.
     */
    public function addWatchers(User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'add_issue_watchers', $this->projectOf($issue));
    }

    public function deleteWatchers(User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'delete_issue_watchers', $this->projectOf($issue));
    }

    public function transitionTo(User $user, Issue $issue, IssueStatus $status): bool
    {
        return $this->workflow->allowedTransitions($issue, $user)->contains('id', $status->id);
    }

    public function manageRelations(User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'manage_issue_relations', $this->projectOf($issue));
    }

    public function viewPrivateNotes(User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'view_private_notes', $this->projectOf($issue));
    }

    public function setNotesPrivate(User $user, Issue $issue): bool
    {
        return $this->authorization->can($user, 'set_notes_private', $this->projectOf($issue));
    }

    /**
     * Redmine 7 has no move permission: project_id is a safe attribute of
     * whoever may edit the issue (attributes_editable?), and the target must
     * be one they may add issues to (allowed_target_projects — see
     * moveTo()).
     */
    public function move(User $user, Issue $issue): bool
    {
        return $this->update($user, $issue);
    }

    /**
     * Moving $issue into $targetProject: Redmine's allowed_target_projects —
     * add_issues there (with a tracker the user may add, see create()).
     */
    public function moveTo(User $user, Issue $issue, Project $targetProject): bool
    {
        return $targetProject->id !== $issue->project_id
            && $this->move($user, $issue)
            && $this->create($user, $targetProject);
    }

    public function copy(User $user, Issue $issue, Project $targetProject): bool
    {
        return $this->authorization->can($user, 'copy_issues', $this->projectOf($issue))
            && $this->create($user, $targetProject);
    }

    /**
     * The issue's project, loaded on demand. Policies are reached from every
     * corner of the app — often with an Issue nobody eager-loaded a project
     * onto — so they resolve it explicitly rather than relying on an
     * implicit lazy load, which Model::preventLazyLoading() forbids outside
     * production.
     */
    private function projectOf(Issue $issue): Project
    {
        return $issue->loadMissing('project')->project;
    }
}
