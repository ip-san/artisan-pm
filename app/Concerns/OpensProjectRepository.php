<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\ScmCapability;
use App\Models\Project;
use App\Models\Repository;

/**
 * For a page about one of a project's repositories: holds the project and
 * the repository, and opens them the way every such page does — the
 * viewer must hold the page's ability in the project, the repository named
 * in the URL (the project's main one when none is) must exist, and it must
 * support what the page shows.
 */
trait OpensProjectRepository
{
    public Project $project;

    public Repository $repository;

    /**
     * @param  string  $ability  the RepositoryPolicy ability the page needs
     * @param  ?ScmCapability  $capability  what the repository's SCM must support for the page to apply (404 otherwise)
     */
    private function openRepository(Project $project, ?string $repositoryParam, string $ability, ?ScmCapability $capability = null): void
    {
        $this->authorize($ability, [Repository::class, $project]);

        $repository = $project->resolveRepository($repositoryParam);
        abort_if($repository === null, 404);
        abort_unless($capability === null || $repository->supports($capability), 404);

        $this->project = $project;
        $this->repository = $repository;
    }
}
