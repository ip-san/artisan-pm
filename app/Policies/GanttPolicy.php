<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Support\Authorization\AuthorizationService;

/**
 * Gantt has no backing model of its own — see CalendarPolicy for the same
 * shape and the reasoning (a view over Issue data gated by its own
 * project module/permission).
 */
final class GanttPolicy
{
    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function view(?User $user, Project $project): bool
    {
        return $this->authorization->can($user, 'view_gantt', $project);
    }

    /**
     * The cross-project Gantt (/issues/gantt): Redmine's
     * find_optional_project runs authorize_global, so it needs view_gantt
     * through some role of the viewer's.
     */
    public function viewGlobally(?User $user): bool
    {
        return $this->authorization->canGlobally($user, 'view_gantt');
    }
}
