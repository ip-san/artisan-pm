<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProjectModuleKey;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;

/**
 * Creates a project the same way from the web form and the REST API,
 * matching Redmine's ProjectsController#create (one action for both): the
 * Project#initialize defaults, the safe_attributes gates on is_public,
 * enabled_module_names and inherit_members, then add_default_member for a
 * non-admin creator. Like the other services, it performs no
 * authorization itself; every caller already gates access (and the
 * parent) before reaching here.
 */
final class ProjectService
{
    /**
     * @param  array<string, mixed>  $attributes  validated project columns
     * @param  array<int, mixed>  $customFieldData  custom_field_id => value, already limited to what $creator may edit
     * @param  array<int, string>|null  $modules  the modules asked for; null for the default ones
     * @param  array<int, int>|null  $trackerIds  the trackers asked for; null for the default ones
     * @param  array<int, int>  $issueCustomFieldIds
     */
    public function create(array $attributes, User $creator, array $customFieldData = [], ?array $modules = null, ?array $trackerIds = null, array $issueCustomFieldIds = []): Project
    {
        // Without select_project_publicity the value asked for is ignored
        // and the site default applies, as when none is given.
        if (! Project::mayChoosePublicity($creator, null)) {
            unset($attributes['is_public']);
        }

        $attributes['is_public'] ??= Setting::get('default_projects_public', true);

        // inherit_members may only be set by someone who can see the parent
        // whose members it would copy.
        if (! Project::mayChooseInheritMembers($creator, $attributes['parent_id'] ?? null)) {
            $attributes['inherit_members'] = false;
        }

        $project = Project::create($attributes);
        $project->setCustomFieldValues($customFieldData);

        // An admin already sees every project regardless of membership, so
        // Redmine only auto-adds a non-admin creator.
        if (! $creator->is_admin) {
            $project->addDefaultMember($creator);
        }

        // Chosen modules only count with select_project_modules.
        $moduleNames = Project::mayChooseModules($creator, null) && $modules !== null ? $modules : Project::defaultModuleNames();
        $project->syncModules(array_map(fn (string $module) => ProjectModuleKey::from($module), $moduleNames));
        $project->trackers()->sync($trackerIds ?? Project::defaultTrackerIds());
        $project->syncIssueCustomFieldIds($issueCustomFieldIds);

        return $project;
    }
}
