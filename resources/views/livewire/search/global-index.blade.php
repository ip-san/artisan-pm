<?php

use App\Concerns\SearchesProjects;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Redmine's actual default search behavior — site-wide, not scoped to one
 * project. search.index (the project-scoped page, kept unchanged) remains
 * the narrower "search within this project" variant reachable from inside
 * a project, matching how Redmine's own search form narrows once you're
 * inside a project rather than replacing the top-level search entirely.
 */
new #[Layout('components.layouts.app')] class extends Component
{
    use SearchesProjects;
    use WithPagination;

    #[Url]
    public bool $myProjectsOnly = false;

    #[Url]
    public bool $bookmarkedOnly = false;

    public function mount(): void
    {
        $this->jumpToIssueIfIdQuery();
    }

    /**
     * Every project the viewer can see at all — SearchService further
     * narrows this per searchable type (view_issues, view_wiki_pages, ...)
     * internally, same as issues.global-index/time-entries.global-index
     * resolve their own visible-project sets.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function visibleProjects(): Collection
    {
        return Project::query()
            ->get()
            ->filter(fn (Project $project) => Gate::allows('view', $project))
            ->values();
    }

    /**
     * Matches Redmine's scope=my_projects (User.current.projects — every
     * project the viewer actually holds membership in, narrower than
     * "publicly visible"), further intersected with visibleProjects() in
     * case membership alone wouldn't already imply visibility.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function searchableProjects(): Collection
    {
        $projects = $this->visibleProjects;

        if (! auth()->check()) {
            return $projects;
        }

        if ($this->myProjectsOnly) {
            $projects = $projects->whereIn('id', auth()->user()->projects()->pluck('projects.id'));
        }

        // Redmine's scope=bookmarks: only the projects the viewer starred.
        if ($this->bookmarkedOnly) {
            $projects = $projects->whereIn('id', auth()->user()->bookmarkedProjects()->pluck('projects.id'));
        }

        return $projects->values();
    }

    /**
     * "#123" (or a bare "123") jumps straight to that issue instead of
     * running a text search — matches search.index's own shortcut, but
     * issue ids are globally unique here so no project scoping is needed
     * to look one up; the visibility check still applies before jumping.
     */
    private function jumpToIssueIfIdQuery(): void
    {
        if (preg_match('/^#?(\d+)$/', trim($this->query), $matches) !== 1) {
            return;
        }

        $issue = Issue::query()->find((int) $matches[1]);

        if ($issue === null || Gate::denies('view', $issue)) {
            return;
        }

        $this->redirect(route('issues.show', [$issue->project, $issue]), navigate: true);
    }
}; ?>

<div>
    <h1 class="text-xl font-semibold text-neutral-900 mb-6">{{ __('検索(全プロジェクト)') }}</h1>

    <x-search.form :placeholder="__('検索キーワード')">
        <label class="flex items-center gap-1.5">
            <input type="checkbox" wire:model="myProjectsOnly" class="rounded border-neutral-300">
            {{ __('自分のプロジェクトのみ') }}
        </label>
        <label class="flex items-center gap-1.5">
            <input type="checkbox" wire:model="bookmarkedOnly" class="rounded border-neutral-300">
            {{ __('ブックマークしたプロジェクトのみ') }}
        </label>
    </x-search.form>

    @if (trim($query) === '')
        <p class="text-sm text-neutral-500">{{ __('検索キーワードを入力してください。') }}</p>
    @else
        <x-search.results :query="$query" :results="$this->results" :paged-results="$this->pagedResults" :type-labels="$this->typeLabels()" />
    @endif
</div>
