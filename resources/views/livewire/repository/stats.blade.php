<?php

use App\Enums\ScmCapability;
use App\Models\Changeset;
use App\Models\Project;
use App\Models\Repository;
use App\Support\Format\DateTimes;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Redmine's RepositoriesController#stats — commits-per-author and
 * commits-per-month breakdowns. `committer` is the SCM's raw free-text
 * field (see RepositorySyncService's docblock on why it isn't resolved to
 * a User here either), so authors are grouped by that exact string, same
 * as Redmine's own commits_per_author chart. Aggregation runs in PHP over
 * the full changeset history rather than a DB-specific date-grouping
 * query, keeping this portable and simple for what's normally a bounded
 * dataset (repository.index already caps its own listing at 100 for the
 * same "this isn't expected to be huge" reasoning).
 */
new #[Layout('components.layouts.app')] class extends Component
{
    public Project $project;

    public Repository $repository;

    public function mount(Project $project, ?string $repositoryParam = null): void
    {
        $this->authorize('viewAny', [Repository::class, $project]);

        $repository = $project->resolveRepository($repositoryParam);
        abort_if($repository === null, 404);
        // B'-03: a Filesystem repository has no log — the page doesn't apply.
        abort_unless($repository->supports(ScmCapability::Log), 404);

        $this->project = $project;
        $this->repository = $repository;
    }

    /**
     * @return EloquentCollection<int, Changeset>
     */
    #[Computed]
    public function changesets(): EloquentCollection
    {
        return $this->repository->changesets()->get(['committer', 'committed_on']);
    }

    /**
     * Committer (raw string) => commit count, highest first.
     *
     * @return Collection<string, int>
     */
    #[Computed]
    public function commitsByAuthor(): Collection
    {
        return $this->changesets
            ->groupBy('committer')
            ->map(fn (EloquentCollection $group) => $group->count())
            ->sortDesc();
    }

    /**
     * "Y-m" => commit count, oldest month first.
     *
     * @return Collection<string, int>
     */
    #[Computed]
    public function commitsByMonth(): Collection
    {
        return $this->changesets
            ->groupBy(fn ($changeset) => DateTimes::local($changeset->committed_on)->format('Y-m'))
            ->map(fn (EloquentCollection $group) => $group->count())
            ->sortKeys();
    }
}; ?>

<div class="max-w-3xl">
    <p class="mb-2 text-sm text-neutral-500">
        <a href="{{ route($repository->routeName('repository.index'), $repository->routeParameters()) }}" class="text-brand-bold hover:underline">{{ __('リポジトリ') }}</a>
    </p>

    <h1 class="mb-6 text-xl font-semibold text-neutral-900">{{ __(':project — リポジトリ統計', ['project' => $project->name]) }}</h1>

    <div class="mb-8 rounded-md border border-neutral-200 bg-surface p-4">
        <h2 class="mb-3 text-sm font-semibold text-neutral-900">{{ __('コミット数(合計 :count 件)', ['count' => $this->changesets->count()]) }}</h2>

        @if ($this->changesets->isEmpty())
            <p class="text-sm text-neutral-500">{{ __('コミットがありません。') }}</p>
        @else
            <h3 class="mb-2 text-xs font-medium text-neutral-500">{{ __('作成者別') }}</h3>
            <div class="mb-6 space-y-2">
                @php $maxAuthorCount = $this->commitsByAuthor->max(); @endphp
                @foreach ($this->commitsByAuthor as $committer => $count)
                    <div wire:key="author-{{ $committer }}" class="flex items-center gap-2 text-sm">
                        <span class="w-40 shrink-0 truncate text-neutral-700" title="{{ $committer }}">{{ $committer }}</span>
                        <div class="h-3 flex-1 overflow-hidden rounded bg-neutral-100">
                            <div class="h-full bg-brand-bold" style="width: {{ $maxAuthorCount > 0 ? ($count / $maxAuthorCount) * 100 : 0 }}%"></div>
                        </div>
                        <span class="w-10 shrink-0 text-right text-neutral-500">{{ $count }}</span>
                    </div>
                @endforeach
            </div>

            <h3 class="mb-2 text-xs font-medium text-neutral-500">{{ __('月別') }}</h3>
            <div class="space-y-2">
                @php $maxMonthCount = $this->commitsByMonth->max(); @endphp
                @foreach ($this->commitsByMonth as $month => $count)
                    <div wire:key="month-{{ $month }}" class="flex items-center gap-2 text-sm">
                        <span class="w-40 shrink-0 text-neutral-700">{{ $month }}</span>
                        <div class="h-3 flex-1 overflow-hidden rounded bg-neutral-100">
                            <div class="h-full bg-brand-bold" style="width: {{ $maxMonthCount > 0 ? ($count / $maxMonthCount) * 100 : 0 }}%"></div>
                        </div>
                        <span class="w-10 shrink-0 text-right text-neutral-500">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
