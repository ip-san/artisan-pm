<?php

use App\Concerns\SearchesProjects;
use App\Models\Issue;
use App\Models\Project;
use App\Support\Authorization\AuthorizationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use SearchesProjects;
    use WithPagination;

    public Project $project;

    #[Url]
    public bool $includeSubprojects = false;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        abort_unless(app(AuthorizationService::class)->can(auth()->user(), 'search_project', $project), 403);

        $this->project = $project;

        $this->jumpToIssueIfIdQuery();
    }

    /**
     * This project alone, or this project plus every descendant the
     * viewer can also see (matching Redmine's scope=subprojects, which
     * expands to @project.self_and_descendants before the per-type
     * view_* permission narrows it further) — kept as a plain _lft/_rgt
     * range query rather than kalnoy's nested-set query macros, matching
     * this app's existing convention (see Project::rootProject()).
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function searchableProjects(): Collection
    {
        if (! $this->includeSubprojects) {
            return collect([$this->project]);
        }

        return Project::query()
            ->where('_lft', '>=', $this->project->_lft)
            ->where('_rgt', '<=', $this->project->_rgt)
            ->get()
            ->filter(fn (Project $candidate) => Gate::allows('view', $candidate))
            ->values();
    }

    /**
     * "#123" (or a bare "123") jumps straight to that issue instead of
     * running a text search — matches Redmine's SearchController, which
     * redirects when the query is an issue-id reference. Falls through
     * to a normal search when the issue doesn't exist here or isn't
     * visible, so no information leaks about other projects' ids.
     */
    private function jumpToIssueIfIdQuery(): void
    {
        if (preg_match('/^#?(\d+)$/', trim($this->query), $matches) !== 1) {
            return;
        }

        $issue = Issue::query()->where('project_id', $this->project->id)->find((int) $matches[1]);

        if ($issue === null || Gate::denies('view', $issue)) {
            return;
        }

        $this->redirect(route('issues.show', [$this->project, $issue]), navigate: true);
    }
}; ?>

<div>
    <h1 class="text-xl font-semibold text-neutral-900 mb-6">{{ __(':project — 検索', ['project' => $project->name]) }}</h1>

    <x-search.form :placeholder="__('検索キーワード(#123 で課題へジャンプ)')">
        <label class="flex items-center gap-1.5">
            <input type="checkbox" wire:model="includeSubprojects" class="rounded border-neutral-300">
            {{ __('サブプロジェクトを含む') }}
        </label>
    </x-search.form>

    @if (trim($query) === '')
        <p class="text-sm text-neutral-500">{{ __('検索キーワードを入力してください。') }}</p>
    @else
        <x-search.results :query="$query" :results="$this->results" :paged-results="$this->pagedResults" :type-labels="$this->typeLabels()" />
    @endif
</div>
