<?php

declare(strict_types=1);

namespace App\Support\Query;

use App\Concerns\BuildsQueryFilterConditions;
use App\Enums\CustomFieldFormat;
use App\Enums\CustomizableType;
use App\Enums\FilterFieldType;
use App\Enums\FilterOperator;
use App\Models\CustomField;
use App\Models\Issue;
use App\Models\IssueStatus;
use App\Models\Project;
use App\Models\User;
use App\Support\Authorization\AuthorizationService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The time entry filters beyond the entry's own columns, after Redmine
 * 7.0's TimeEntryQuery#initialize_available_filters: the issue's
 * attributes (Redmine's issue.* filters, keyed issue_* here since a dot
 * would be read as a nested path by the lists' Livewire/URL state), the
 * user's group and role (user.group / user.role), the author, the
 * project's status and the comments.
 *
 * Like Redmine's left_join_issue, which joins only the issues the viewer
 * may see, an issue_* filter only ever looks at visible issues: an entry
 * logged on an issue the viewer cannot see never matches a positive
 * condition on that issue, and counts as "no issue" for the negated ones.
 * Redmine's own issue.fixed_version_id and issue.parent_id conditions skip
 * that check; here they apply it too.
 */
final class TimeEntryExtraFilterFields
{
    use BuildsQueryFilterConditions;

    /** @var ?Collection<int, Project> */
    private ?Collection $resolvedScopeProjects = null;

    /**
     * @param  Closure(): Collection<int, Project>  $scopeProjects  the projects whose entries the list covers, resolved only when a filter needs them
     * @param  ?Project  $listProject  the project whose list it is, null for the cross-project list
     */
    public function __construct(
        private readonly Closure $scopeProjects,
        private readonly ?User $viewer,
        private readonly AuthorizationService $authorization,
        private readonly ?Project $listProject = null,
    ) {}

    /**
     * @return array<int, FilterableField>
     */
    public function fields(): array
    {
        $listOperators = [FilterOperator::Equals, FilterOperator::NotEquals, FilterOperator::In, FilterOperator::NotIn];
        $optionalListOperators = [...$listOperators, FilterOperator::IsEmpty, FilterOperator::IsNotEmpty];

        return array_merge(array_values(array_filter([
            $this->issueId(),
            $this->issueAttribute('issue_tracker_id', __('課題のトラッカー'), FilterFieldType::Select, $listOperators,
                fn (Builder $issues, FilterOperator $operator, array $values) => FilterOperatorApplier::apply($issues, 'issues.tracker_id', $operator, $values),
                fn () => $this->scopeProjects()->flatMap(fn (Project $project) => $project->trackers)->unique('id')->sortBy('position')->pluck('name', 'id')->all()),
            $this->issueParentId(),
            $this->issueAttribute('issue_status_id', __('課題のステータス'), FilterFieldType::Select, $listOperators,
                fn (Builder $issues, FilterOperator $operator, array $values) => FilterOperatorApplier::apply($issues, 'issues.status_id', $operator, $values),
                fn () => IssueStatus::query()->orderBy('position')->pluck('name', 'id')->all()),
            $this->issueAttribute('issue_fixed_version_id', __('課題の対象バージョン'), FilterFieldType::Select, $listOperators,
                fn (Builder $issues, FilterOperator $operator, array $values) => FilterOperatorApplier::apply($issues, 'issues.fixed_version_id', $operator, $values),
                fn () => $this->scopeProjects()->flatMap(fn (Project $project) => $project->versions)->unique('id')->pluck('name', 'id')->all()),
            $this->listProject === null ? null : $this->issueAttribute('issue_category_id', __('課題のカテゴリ'), FilterFieldType::Select, $optionalListOperators,
                fn (Builder $issues, FilterOperator $operator, array $values) => FilterOperatorApplier::apply($issues, 'issues.category_id', $operator, $values),
                fn () => $this->listProject->issueCategories->pluck('name', 'id')->all()),
            $this->issueAttribute('issue_subject', __('課題の題名'), FilterFieldType::Text, [FilterOperator::Contains, FilterOperator::ContainsAny, FilterOperator::NotContains, FilterOperator::StartsWith, FilterOperator::EndsWith],
                function (Builder $issues, FilterOperator $operator, array $values): void {
                    self::applyText($issues, 'issues.subject', $operator, $values);
                }),
            $this->groupMembershipFilter('user_group', __('ユーザーのグループ'), $optionalListOperators, 'user_id'),
            $this->userRole($optionalListOperators),
            $this->projectStatusFilter(),
            new CallbackFilter(
                'comments',
                __('コメント'),
                FilterFieldType::Text,
                self::textOperators(),
                function (Builder $query, FilterOperator $operator, array $values): Builder {
                    self::applyText($query, $query->qualifyColumn('comments'), $operator, $values);

                    return $query;
                },
            ),
        ])), $this->customFieldFields());
    }

    /**
     * Redmine's custom field filters of a time entry list
     * (add_custom_fields_filters / add_associations_custom_fields_filters):
     * the entry's own fields (cf_N), and those of its issue (issue_cf_N),
     * project (project_cf_N) and user (user_cf_N). Only fields marked "used
     * as filter" that the viewer may see in one of the listed projects are
     * offered, and each only looks at the rows of the projects where the
     * viewer may see it (CustomFieldVisibility, A1-37): a negated operator
     * does not match the rows where the field is hidden. User fields are
     * shown to administrators only here, so they are offered to them only.
     *
     * @return array<int, FilterableField>
     */
    private function customFieldFields(): array
    {
        $fields = CustomField::query()
            ->whereIn('customized_type', [CustomizableType::TimeEntry, CustomizableType::Issue, CustomizableType::Project, CustomizableType::User])
            ->where('is_filter', true)
            ->where('field_format', '!=', CustomFieldFormat::Attachment)
            ->with(['projects', 'roles'])
            ->orderBy('position')
            ->get();

        if ($fields->isEmpty()) {
            return [];
        }

        $visibility = CustomFieldVisibility::for($this->viewer);
        $projects = $this->scopeProjects();
        $filters = [];

        foreach ($fields as $field) {
            if ($field->customized_type === CustomizableType::User) {
                if ($this->viewer?->is_admin) {
                    $filters[] = $this->userCustomField($field);
                }

                continue;
            }

            $applicable = $projects->filter(fn (Project $project) => $field->appliesToProject($project))->values();
            $visibleIds = $visibility->visibleProjectIds($field, $applicable) ?? $applicable->pluck('id')->all();

            if ($visibleIds === []) {
                continue;
            }

            $filters[] = match ($field->customized_type) {
                CustomizableType::TimeEntry => new CustomFieldFilter($field, $visibleIds),
                CustomizableType::Issue => $this->issueCustomField($field, $visibleIds),
                default => $this->projectCustomField($field, $visibleIds),
            };
        }

        return $filters;
    }

    /**
     * Redmine's issue.cf_N: a condition on the entry's issue, among the
     * visible issues of the projects where the field is visible.
     *
     * @param  array<int, int>  $visibleProjectIds
     */
    private function issueCustomField(CustomField $field, array $visibleProjectIds): FilterableField
    {
        $condition = new CustomFieldFilter($field, $visibleProjectIds);

        return $this->issueAttribute(
            "issue_cf_{$field->id}",
            __('課題の:name', ['name' => $field->name]),
            $condition->type(),
            $condition->operators(),
            function (Builder $issues, FilterOperator $operator, array $values) use ($condition): void {
                $condition->apply($issues, $operator, $values);
            },
            fn () => $condition->options(),
        );
    }

    /**
     * Redmine's project.cf_N: the entry's project has a matching value.
     *
     * @param  array<int, int>  $visibleProjectIds
     */
    private function projectCustomField(CustomField $field, array $visibleProjectIds): FilterableField
    {
        return self::relatedCustomFieldFilter(
            $field,
            "project_cf_{$field->id}",
            __('プロジェクトの:name', ['name' => $field->name]),
            'project_id',
            fn () => Project::query()->select('projects.id')->whereIn('projects.id', $visibleProjectIds),
            fn (Builder $query, string $column, Builder $matching) => $query->whereIn($column, $visibleProjectIds)->whereNotIn($column, $matching),
        );
    }

    /**
     * Redmine's user.cf_N: the entry's user has a matching value.
     */
    private function userCustomField(CustomField $field): FilterableField
    {
        return self::relatedCustomFieldFilter(
            $field,
            "user_cf_{$field->id}",
            __('ユーザーの:name', ['name' => $field->name]),
            'user_id',
            fn () => User::query()->select('users.id'),
            fn (Builder $query, string $column, Builder $matching) => $query->whereNotIn($column, $matching),
        );
    }

    /**
     * Redmine's sql_for_issue_id_field (a :tree filter): "is" the given
     * issues, "contains" them and every issue below them, none/any: no
     * issue / some issue. The issue column sorts by the issue number.
     */
    private function issueId(): FilterableField
    {
        return new CallbackFilter(
            'issue_id',
            __('課題'),
            FilterFieldType::IdList,
            self::treeOperators(),
            function (Builder $query, FilterOperator $operator, array $values): Builder {
                $column = $query->qualifyColumn('issue_id');

                if ($operator === FilterOperator::IsEmpty) {
                    return $query->whereNull($column);
                }

                if ($operator === FilterOperator::IsNotEmpty) {
                    return $query->whereNotNull($column);
                }

                if ($values === []) {
                    return $query;
                }

                $ids = self::idList($values);

                if ($ids === []) {
                    return $query->whereRaw('1 = 0');
                }

                if ($operator === FilterOperator::Contains) {
                    return $query->whereIn($column, $this->visibleIssues()->select('issues.id')
                        ->where(function (Builder $tree) use ($ids): void {
                            $tree->whereIn('issues.id', $ids)->orWhere(function (Builder $below) use ($ids): void {
                                self::whereDescendantOf($below, $ids);
                            });
                        }));
                }

                return $query->whereIn($column, $ids);
            },
            // Redmine's "issues.id": the issue number, a hidden issue's too (its cell shows it).
            sorter: fn (Builder $query, string $direction): Builder => $query->orderBy($query->qualifyColumn('issue_id'), $direction),
        );
    }

    /**
     * Redmine's sql_for_issue_parent_id_field: "is" the children of the
     * given issues, "contains" everything below them; none/any: the issue
     * has no parent (or there is no visible issue) / has one.
     */
    private function issueParentId(): FilterableField
    {
        return $this->issueAttribute('issue_parent_id', __('課題の親課題'), FilterFieldType::IdList, self::treeOperators(),
            function (Builder $issues, FilterOperator $operator, array $values): void {
                if ($operator === FilterOperator::IsNotEmpty) {
                    $issues->whereNotNull('issues.parent_id');

                    return;
                }

                $ids = self::idList($values);

                if ($ids === []) {
                    $issues->whereRaw('1 = 0');
                } elseif ($operator === FilterOperator::Contains) {
                    self::whereDescendantOf($issues, $ids);
                } else {
                    $issues->whereIn('issues.parent_id', $ids);
                }
            });
    }

    /**
     * Redmine's user.role (keyed user_role): the entry's user holds one of
     * the roles in the entry's project (none/any: is not / is a member of
     * it at all).
     *
     * @param  array<int, FilterOperator>  $operators
     */
    private function userRole(array $operators): FilterableField
    {
        return new CallbackFilter(
            'user_role',
            __('ユーザーのロール'),
            FilterFieldType::Select,
            $operators,
            fn (Builder $query, FilterOperator $operator, array $values) => $this->applyRole($query, 'user_id', $operator, $values),
            fn () => self::roleOptions(),
        );
    }

    /**
     * A filter on an attribute of the entry's issue. $condition narrows
     * the visible issues with the positive form of the operator; "is not",
     * "none of" and "none" are its negation, which, as with Redmine's LEFT
     * JOIN, also matches an entry without a (visible) issue.
     *
     * @param  array<int, FilterOperator>  $operators
     * @param  Closure(Builder<Issue>, FilterOperator, array<int, mixed>): mixed  $condition
     * @param  ?Closure(): array<int|string, string>  $options
     */
    private function issueAttribute(string $key, string $label, FilterFieldType $type, array $operators, Closure $condition, ?Closure $options = null): FilterableField
    {
        return new CallbackFilter(
            $key,
            $label,
            $type,
            $operators,
            function (Builder $query, FilterOperator $operator, array $values) use ($condition): Builder {
                if ($operator->requiresValue() && $values === []) {
                    return $query;
                }

                $positive = match ($operator) {
                    FilterOperator::NotEquals => FilterOperator::Equals,
                    FilterOperator::NotIn => FilterOperator::In,
                    FilterOperator::IsEmpty => FilterOperator::IsNotEmpty,
                    default => $operator,
                };

                $issues = $this->visibleIssues()->select('issues.id');
                $issues->where(function (Builder $matching) use ($condition, $positive, $values): void {
                    $condition($matching, $positive, $values);
                });
                $column = $query->qualifyColumn('issue_id');

                return $positive === $operator
                    ? $query->whereIn($column, $issues)
                    : $query->where(fn (Builder $other) => $other->whereNull($column)->orWhereNotIn($column, $issues));
            },
            $options,
        );
    }

    /**
     * The issues the viewer may see in the projects the list covers (a
     * project where the viewer lacks view_issues contributes none).
     *
     * @return Builder<Issue>
     */
    private function visibleIssues(): Builder
    {
        $issueProjects = $this->scopeProjects()
            ->filter(fn (Project $project) => $this->authorization->can($this->viewer, 'view_issues', $project))
            ->values();

        return Issue::query()->visibleToAcrossProjects($this->viewer, $issueProjects);
    }
}
