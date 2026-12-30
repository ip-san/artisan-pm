<?php

declare(strict_types=1);

namespace App\Support\Issues;

use App\Models\Issue;
use App\Models\Journal;
use App\Models\Project;
use App\Models\User;
use App\Support\Authorization\AuthorizationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Preloads, for a page of issues, the newest journal the viewer may read
 * (Redmine's Issue.load_visible_last_updated_by) and the newest one with
 * notes (load_visible_last_notes), as the issue list's last updater and
 * last notes columns show them. A journal is readable as in Redmine's
 * Journal.visible_notes_condition: public notes, the viewer's own, and
 * private ones in projects where the viewer holds view_private_notes.
 * They are set as the issues' lastJournal and lastNotesJournal relations;
 * an issue with no readable journal gets null.
 */
final class VisibleJournals
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    /**
     * @param  iterable<int, Issue>  $issues
     */
    public function preloadLast(iterable $issues, ?User $viewer, bool $withNotesOnly): void
    {
        $issues = collect($issues);

        if ($issues->isEmpty()) {
            return;
        }

        $latestIds = $this->readable(Journal::query(), $issues, $viewer)
            ->when($withNotesOnly, fn (Builder $journals) => $journals->whereNotNull('notes')->where('notes', '<>', ''))
            ->groupBy('issue_id')
            ->selectRaw('MAX(id) as id')
            ->pluck('id');

        $journals = Journal::query()->whereIn('id', $latestIds)->with('user')->get()->keyBy('issue_id');

        foreach ($issues as $issue) {
            $issue->setRelation($withNotesOnly ? 'lastNotesJournal' : 'lastJournal', $journals->get($issue->id));
        }
    }

    /**
     * @param  Builder<Journal>  $journals
     * @param  Collection<int, Issue>  $issues
     * @return Builder<Journal>
     */
    private function readable(Builder $journals, Collection $issues, ?User $viewer): Builder
    {
        $journals->whereIn('issue_id', $issues->pluck('id'));

        if ($viewer?->is_admin) {
            return $journals;
        }

        $privateNoteProjectIds = Project::query()->whereIn('id', $issues->pluck('project_id')->unique())->get()
            ->filter(fn (Project $project) => $this->authorization->can($viewer, 'view_private_notes', $project))
            ->pluck('id');
        $privateNoteIssueIds = $issues->whereIn('project_id', $privateNoteProjectIds)->pluck('id');

        return $journals->where(function (Builder $visible) use ($viewer, $privateNoteIssueIds): void {
            $visible->where('private_notes', false);

            if ($viewer !== null) {
                $visible->orWhere('user_id', $viewer->id);
            }

            if ($privateNoteIssueIds->isNotEmpty()) {
                $visible->orWhereIn('issue_id', $privateNoteIssueIds);
            }
        });
    }
}
