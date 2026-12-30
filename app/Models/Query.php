<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\OrderPreservingJson;
use App\Enums\QueryType;
use App\Enums\QueryVisibility;
use App\Support\Authorization\AuthorizationService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

#[Fillable([
    'name', 'type', 'user_id', 'project_id', 'visibility',
    'filters', 'column_names', 'sort_criteria', 'group_by', 'options',
])]
final class Query extends Model
{
    protected function casts(): array
    {
        return [
            'type' => QueryType::class,
            'visibility' => QueryVisibility::class,
            'filters' => OrderPreservingJson::class,
            'column_names' => 'array',
            'sort_criteria' => 'array',
            'options' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Only meaningful when visibility is Roles — matches Redmine's
     * queries_roles pivot.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'query_role');
    }

    /**
     * Matches Redmine's Query#visible?, including anonymous visitors
     * (nullable $user — a public project's issue list can be reachable
     * without logging in). A project-less (global, `project_id IS NULL`)
     * query's Roles case checks membership on ANY project instead of
     * intersecting roles within a single one, matching Redmine's own
     * project-nil branch.
     *
     * @param  Collection<int, int>|null  $userRoleIds  the viewer's role ids for this query's project, when already resolved by the caller (visibleIn() passes them so a listing doesn't re-resolve per row) — ignored for a global query, which always resolves its own any-project membership check
     */
    public function visibleTo(?User $user, ?Collection $userRoleIds = null): bool
    {
        // Redmine's ProjectAdminQuery#visible? and UserQuery#visible?:
        // administrators only, all of them, whoever saved it and whatever
        // its visibility.
        if ($this->type?->isAdminOnly()) {
            return (bool) $user?->is_admin;
        }

        if ($user?->is_admin || ($user !== null && $this->user_id === $user->id)) {
            return true;
        }

        return match ($this->visibility) {
            QueryVisibility::Public => true,
            QueryVisibility::Roles => $this->project !== null
                ? ($userRoleIds ?? app(AuthorizationService::class)->rolesFor($user, $this->project)->pluck('id'))
                    ->intersect($this->roles->pluck('id'))->isNotEmpty()
                : $user !== null && app(AuthorizationService::class)->hasAnyMembershipWithRoles($user, $this->roles->pluck('id')),
            QueryVisibility::Private => false,
        };
    }

    /**
     * Leaves out the other users' private queries: those nobody but their
     * owner sees listed.
     *
     * @param  Builder<Query>  $query
     * @return Builder<Query>
     */
    public function scopeNotPrivateToOthers(Builder $query, ?User $user): Builder
    {
        return $query->where(function (Builder $visible) use ($user): void {
            $visible->where('visibility', '<>', QueryVisibility::Private->value);

            if ($user !== null) {
                $visible->orWhere('user_id', $user->id);
            }
        });
    }

    /**
     * The saved queries of $type a user should see listed on $project —
     * matches Redmine's Query.visible scope. Includes global
     * (`project_id IS NULL`) queries alongside the project's own, since
     * Redmine's global_or_on_project scope makes a global query appear on
     * every project's list too. Other users' private queries are excluded
     * in SQL (they can never pass visibleTo(), for admins too — Redmine's
     * visible scope has the same admin behavior, even though direct
     * access via visible? allows them); the roles-scoped check that can't
     * be expressed as one SQL predicate runs in memory with the viewer's
     * roles resolved once.
     *
     * @return Collection<int, Query>
     */
    public static function visibleIn(Project $project, QueryType $type, ?User $user): Collection
    {
        $userRoleIds = app(AuthorizationService::class)->rolesFor($user, $project)->pluck('id');

        return self::query()
            ->where('type', $type->value)
            ->where(fn ($q) => $q->where('project_id', $project->id)->orWhereNull('project_id'))
            ->notPrivateToOthers($user)
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->each(function (Query $query) use ($project) {
                if ($query->project_id === $project->id) {
                    $query->setRelation('project', $project);
                }
            })
            ->filter(fn (Query $query) => $query->visibleTo($user, $userRoleIds))
            ->values();
    }

    /**
     * The global (project-less) saved queries of $type a user should see
     * from a cross-project view — matches Redmine's Query.visible scope
     * restricted to `project_id IS NULL` rows, which is what the
     * cross-project issue index effectively shows for the "for all
     * projects" query dropdown.
     *
     * @return Collection<int, Query>
     */
    public static function visibleGlobally(QueryType $type, ?User $user): Collection
    {
        if ($type->isAdminOnly()) {
            return $user?->is_admin
                ? self::query()->whereNull('project_id')->where('type', $type->value)->orderBy('name')->get()
                : collect();
        }

        return self::query()
            ->whereNull('project_id')
            ->where('type', $type->value)
            ->notPrivateToOthers($user)
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->filter(fn (Query $query) => $query->visibleTo($user))
            ->values();
    }

    /**
     * Matches Redmine's Query#editable_by? (queries_controller.rb's
     * find_query before_action gates edit/update/destroy with this same
     * check): an admin may edit any query; the owner may edit their own
     * private one; a public or roles-visible query tied to a project may
     * be edited by anyone holding manage_public_queries there — but a
     * project-less (is_for_all) public/roles query is admin-only, since
     * there is no single project to hold that permission against
     * (resolveVisibility() applies the same rule when saving one).
     */
    public function editableBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->is_admin || ($this->visibility === QueryVisibility::Private && $this->user_id === $user->id)) {
            return true;
        }

        return $this->visibility !== QueryVisibility::Private
            && $this->project_id !== null
            && app(AuthorizationService::class)->can($user, 'manage_public_queries', $this->project);
    }

    /**
     * The visibility to actually persist for a save request — only a
     * manage_public_queries holder can make a query anything but
     * private. Matches Redmine's QueriesController#new/#create, which
     * silently forces VISIBILITY_PRIVATE for anyone else rather than
     * rejecting the submission outright. A project-less (global) save has
     * no single project to check the permission against, so — matching
     * Redmine's User#allowed_to?(action, nil) which only consults
     * options[:global] (unused here) and otherwise returns false — only
     * admins may set a global query's visibility to anything but private.
     */
    public static function resolveVisibility(?User $user, string $requested, ?Project $project): string
    {
        $canManagePublicly = $project !== null
            ? app(AuthorizationService::class)->can($user, 'manage_public_queries', $project)
            : $user !== null && $user->is_admin;

        return $canManagePublicly ? $requested : QueryVisibility::Private->value;
    }
}
