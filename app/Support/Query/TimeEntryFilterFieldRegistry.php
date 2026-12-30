<?php

declare(strict_types=1);

namespace App\Support\Query;

use App\Enums\FilterFieldType;
use App\Enums\FilterOperator;
use App\Models\Enumeration;
use App\Models\Member;
use App\Models\Project;
use App\Models\User;
use App\Support\Authorization\AuthorizationService;
use App\Support\Issues\SubprojectScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds the filterable/sortable field set for a project's time entries —
 * mirrors IssueFilterFieldRegistry's shape (the entry's own columns plus
 * TimeEntryExtraFilterFields' issue/user/project filters) so TimeEntry
 * list/report views reuse the exact same QueryFilterEngine the issue list
 * does. $viewer defaults to the signed-in user.
 */
final class TimeEntryFilterFieldRegistry
{
    /**
     * @param  ?Collection<int, Project>  $scopeProjects  the project and the subprojects the list takes in (SubprojectScope); just the project when null
     * @return Collection<string, FilterableField>
     */
    public static function forProject(Project $project, ?User $viewer = null, ?Collection $scopeProjects = null): Collection
    {
        $viewer ??= auth()->user();
        $scopeProjects ??= collect([$project]);
        $users = fn () => $scopeProjects->count() > 1
            ? User::query()->whereIn('id', Member::query()->select('user_id')->whereIn('project_id', $scopeProjects->pluck('id')))->get()
            : $project->users;

        $fields = self::nativeFields(
            SubprojectScope::filter($project, $viewer, forTimeEntries: true),
            $users,
            fn () => $project->activities(includeInactive: true),
        );

        $extraFields = (new TimeEntryExtraFilterFields(fn () => $scopeProjects, $viewer, app(AuthorizationService::class), $project))->fields();

        return collect($fields)->concat($extraFields)->keyBy(fn (FilterableField $field) => $field->key());
    }

    /**
     * Cross-project variant of forProject() for the global time entries
     * list — user_id/activity_id options become the union across every
     * given project (each project can have its own activity
     * enable/disable overrides) instead of one project's own.
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<string, FilterableField>
     */
    public static function forProjects(Collection $projects, ?User $viewer = null): Collection
    {
        $viewer ??= auth()->user();

        $fields = self::nativeFields(
            new NativeColumnFilter('project_id', __('プロジェクト'), 'project_id', FilterFieldType::Select, self::selectOperators(), fn () => $projects->pluck('name', 'id')->all(), sortUsing: AssociationSort::byName('projects', 'project_id')),
            fn () => $projects->flatMap(fn (Project $project) => $project->users)->unique('id'),
            fn () => $projects->flatMap(fn (Project $project) => $project->activities(includeInactive: true))->unique('id'),
        );

        $extraFields = (new TimeEntryExtraFilterFields(fn () => $projects, $viewer, app(AuthorizationService::class)))->fields();

        return collect($fields)->concat($extraFields)->keyBy(fn (FilterableField $field) => $field->key());
    }

    /**
     * The columns that sort without being a filter: the week (Redmine's
     * ["tyear", "tweek"]: the calendar year, then the ISO week of the date)
     * and, where the project filter is subproject_id, the project by name.
     *
     * @return Collection<string, FilterableField>
     */
    public static function sortOnlyFields(): Collection
    {
        return collect([
            'tweek' => self::sortOnlyField('tweek', __('週'), function (Builder $query, string $direction): Builder {
                $spentOn = $query->qualifyColumn('spent_on');

                return SqlDialect::isMysqlFamily($query)
                    ? $query->orderByRaw("YEAR({$spentOn}) {$direction}")->orderByRaw("WEEK({$spentOn}, 3) {$direction}")
                    : $query->orderByRaw("EXTRACT(YEAR FROM {$spentOn}) {$direction}")->orderByRaw("EXTRACT(WEEK FROM {$spentOn}) {$direction}");
            }),
            'project_id' => self::sortOnlyField('project_id', __('プロジェクト'), AssociationSort::byName('projects', 'project_id')),
        ]);
    }

    /**
     * @param  Closure(Builder<*>, string): Builder<*>  $sorter
     */
    private static function sortOnlyField(string $key, string $label, Closure $sorter): FilterableField
    {
        return new CallbackFilter($key, $label, FilterFieldType::Select, [], fn (Builder $query): Builder => $query, sorter: $sorter);
    }

    /**
     * The entry's own columns, after the list's project filter
     * ($projectFilter — subprojects on a project's list, the project itself
     * on the cross-project one), with the select options drawn from the
     * given people and activities.
     *
     * @param  Closure(): Collection<int, User>  $users
     * @param  Closure(): Collection<int, Enumeration>  $activities
     * @return array<int, FilterableField>
     */
    private static function nativeFields(?FilterableField $projectFilter, Closure $users, Closure $activities): array
    {
        $selectOperators = self::selectOperators();
        $dateOperators = self::dateOperators();

        return array_values(array_filter([
            $projectFilter,
            new NativeColumnFilter('user_id', __('ユーザー'), 'user_id', FilterFieldType::Select, $selectOperators, fn () => User::nameOptions($users()), sortUsing: AssociationSort::user('user_id')),
            new NativeColumnFilter('author_id', __('作成者'), 'author_id', FilterFieldType::Select, $selectOperators, fn () => User::nameOptions($users()), sortUsing: AssociationSort::user('author_id')),
            new NativeColumnFilter('activity_id', __('作業分類'), 'activity_id', FilterFieldType::Select, $selectOperators, fn () => $activities()->pluck('name', 'id')->all(), sortUsing: AssociationSort::byPosition('enumerations', 'activity_id')),
            // Redmine sorts the date by ["spent_on", "created_on"], both in the sort's direction.
            new NativeColumnFilter('spent_on', __('日付'), 'spent_on', FilterFieldType::Date, $dateOperators, sortUsing: fn (Builder $query, string $direction): Builder => $query
                ->orderBy($query->qualifyColumn('spent_on'), $direction)
                ->orderBy($query->qualifyColumn('created_at'), $direction)),
            new NativeColumnFilter('created_at', __('作成日'), 'created_at', FilterFieldType::Date, $dateOperators, storesTime: true),
            new NativeColumnFilter('hours', __('時間'), 'hours', FilterFieldType::Integer, self::integerOperators()),
        ]));
    }

    /**
     * @return array<int, FilterOperator>
     */
    private static function selectOperators(): array
    {
        return [FilterOperator::Equals, FilterOperator::NotEquals, FilterOperator::In, FilterOperator::NotIn];
    }

    /**
     * @return array<int, FilterOperator>
     */
    private static function dateOperators(): array
    {
        return FilterOperator::dateChoices(withEmptiness: false);
    }

    /**
     * @return array<int, FilterOperator>
     */
    private static function integerOperators(): array
    {
        return [FilterOperator::Equals, FilterOperator::GreaterOrEqual, FilterOperator::LessOrEqual, FilterOperator::Between];
    }
}
