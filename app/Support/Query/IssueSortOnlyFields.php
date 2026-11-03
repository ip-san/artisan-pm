<?php

declare(strict_types=1);

namespace App\Support\Query;

use App\Enums\CustomizableType;
use App\Enums\FilterFieldType;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\Authorization\AuthorizationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The issue list's columns that sort though they are not offered as
 * filters: the issue number (Redmine's "#" column), every issue custom
 * field the list offers as a column, as Redmine's column headers do, and
 * the computed columns Redmine sorts in SQL (IssueComputedSortFields).
 *
 * Redmine sorts by a query's sort criteria the same way wherever the
 * query is run — the issue list, issues.atom, the REST API's `sort` and
 * a saved query's sort_criteria, and My Page's saved-query block — so
 * each of them hands these to QueryFilterEngine::applySort(). Custom
 * fields keep the list's role visibility: a field the viewer may see in
 * none of the listed projects is no column, and on rows of a project
 * where it is hidden its value sorts as blank.
 */
final class IssueSortOnlyFields
{
    /**
     * The sort-only fields of an issue list over $scopeProjects, for
     * callers that do not otherwise work out the list's custom fields.
     *
     * @param  ?Project  $project  the list's project, or null for the cross-project list
     * @param  Collection<int, Project>  $scopeProjects  the projects whose issues the list covers
     * @return Collection<string, FilterableField>
     */
    public static function for(?Project $project, Collection $scopeProjects, ?User $viewer): Collection
    {
        $customFields = self::customFields($project, $scopeProjects, $viewer);

        return self::fields(
            $customFields,
            self::customFieldVisibleProjectIds($customFields, $scopeProjects, $viewer),
            $scopeProjects,
            $viewer,
            self::timeEntryProjects($scopeProjects, $viewer)->isNotEmpty(),
        );
    }

    /**
     * @param  Collection<int, CustomField>  $customFields  the list's custom fields (customFields())
     * @param  array<int, array<int, int>|null>  $customFieldVisibleProjectIds  per field, customFieldVisibleProjectIds()
     * @param  Collection<int, Project>  $scopeProjects  the projects whose issues the list covers
     * @param  bool  $canViewTimeEntries  whether the list offers the spent time columns
     * @return Collection<string, FilterableField>
     */
    public static function fields(Collection $customFields, array $customFieldVisibleProjectIds, Collection $scopeProjects, ?User $viewer, bool $canViewTimeEntries): Collection
    {
        return $customFields
            ->toBase()
            ->mapWithKeys(fn (CustomField $field): array => ["cf_{$field->id}" => new CustomFieldFilter($field, $customFieldVisibleProjectIds[$field->id] ?? null)])
            ->merge(['id' => new NativeColumnFilter('id', '#', 'issues.id', FilterFieldType::Integer, [])])
            ->merge((new IssueComputedSortFields($scopeProjects, $viewer, app(AuthorizationService::class), $canViewTimeEntries))->fields());
    }

    /**
     * The issue custom fields the list offers as columns: those of the
     * project — or, on the cross-project list, of any listed project —
     * that the viewer may see in at least one listed project.
     *
     * @param  Collection<int, Project>  $scopeProjects
     * @return Collection<int, CustomField>
     */
    public static function customFields(?Project $project, Collection $scopeProjects, ?User $viewer): Collection
    {
        return CustomFieldVisibility::for($viewer)->visibleInAny(
            CustomField::query()
                ->where('customized_type', CustomizableType::Issue)
                ->with(['projects', 'roles'])
                ->orderBy('position')
                ->get()
                ->filter(fn (CustomField $field) => $project === null
                    ? $scopeProjects->contains(fn (Project $candidate) => $field->appliesToProject($candidate))
                    : $field->appliesToProject($project)),
            $scopeProjects,
        );
    }

    /**
     * Per custom field, the listed projects where the viewer may see it
     * (null: all of them). Redmine's QueryCustomFieldColumn#value_object
     * and visibility_by_project_condition: on a subproject's rows where
     * the viewer lacks the field's role the value is absent — blank cell,
     * blank in CSV/PDF, excluded from grouping and sorted as blank.
     *
     * @param  Collection<int, CustomField>  $customFields
     * @param  Collection<int, Project>  $scopeProjects
     * @return array<int, array<int, int>|null>
     */
    public static function customFieldVisibleProjectIds(Collection $customFields, Collection $scopeProjects, ?User $viewer): array
    {
        $visibility = CustomFieldVisibility::for($viewer);

        return $customFields
            ->mapWithKeys(fn (CustomField $field) => [$field->id => $visibility->visibleProjectIds($field, $scopeProjects)])
            ->all();
    }

    /**
     * The listed projects the viewer may see time entries in; the spent
     * time columns are offered only when there is one (Redmine's
     * IssueQuery#available_columns).
     *
     * @param  Collection<int, Project>  $scopeProjects
     * @return Collection<int, Project>
     */
    public static function timeEntryProjects(Collection $scopeProjects, ?User $viewer): Collection
    {
        $gate = Gate::forUser($viewer);

        return $scopeProjects->filter(fn (Project $project) => $gate->allows('viewAny', [TimeEntry::class, $project]))->values();
    }
}
