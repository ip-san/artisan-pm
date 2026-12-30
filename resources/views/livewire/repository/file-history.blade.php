<?php

use App\Enums\ScmCapability;
use App\Models\Changeset;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public Project $project;

    public Repository $repository;

    public string $path;

    public function mount(Project $project, string $path, ?string $repositoryParam = null): void
    {
        $this->authorize('browse', [Repository::class, $project]);

        $repository = $project->resolveRepository($repositoryParam);
        abort_if($repository === null, 404);
        // B'-03: a Filesystem repository has no log — the page doesn't apply.
        abort_unless($repository->supports(ScmCapability::Log), 404);

        $this->project = $project;
        $this->repository = $repository;
        $this->path = trim($path, '/');
    }

    /**
     * Every changeset that touched this file, newest first, following
     * rename/move chains back through the file's earlier paths — matches
     * Redmine's RepositoriesController#changes combined with `git log
     * --follow`-style rename tracking. Walks changesets newest-first (the
     * only direction that works: a rename's ChangesetFile only records
     * *where the file came from*, not where it goes next), switching to
     * the pre-rename path as soon as a changeset's matching file row
     * carries a from_path, so earlier changesets are then matched against
     * that older path instead. Reads from the already-synced
     * ChangesetFile rows rather than shelling out to the VCS again.
     *
     * @return Collection<int, array{changeset: Changeset, path: string}>
     */
    #[Computed]
    public function changesets(): Collection
    {
        $currentPath = $this->path;
        $matches = collect();

        $changesets = $this->repository->changesets()->with('files')->orderByDesc('id')->get();

        foreach ($changesets as $changeset) {
            $file = $changeset->files->firstWhere('path', $currentPath);

            if ($file === null) {
                continue;
            }

            $matches->push(['changeset' => $changeset, 'path' => $currentPath]);

            if ($file->from_path !== null) {
                $currentPath = $file->from_path;
            }
        }

        return $matches;
    }
}; ?>

<div>
    <div class="mb-6">
        <p class="text-sm text-neutral-500">
            <a href="{{ route($repository->routeName('repository.index'), $repository->routeParameters()) }}" class="text-brand-bold hover:underline">{{ __('リポジトリ') }}</a>
            /
            <a href="{{ route($repository->routeName('repository.entry'), $repository->routeParameters(['path' => $this->path])) }}" class="text-brand-bold hover:underline">
                {{ $this->path }}
            </a>
        </p>
        <h1 class="text-xl font-semibold text-neutral-900 font-mono">{{ __('履歴: :path', ['path' => $this->path]) }}</h1>
    </div>

    @if ($this->changesets->isEmpty())
        <p class="text-sm text-neutral-500">{{ __('このファイルの変更履歴が見つかりませんでした。') }}</p>
    @else
        <ul class="space-y-2">
            @foreach ($this->changesets as $match)
                @php $changeset = $match['changeset']; @endphp
                <li wire:key="file-history-{{ $changeset->id }}" class="rounded-md border border-neutral-200 bg-surface p-3">
                    <div class="flex items-center gap-2">
                        <a href="{{ route($repository->routeName('repository.show'), $repository->routeParameters(['changeset' => $changeset, 'path' => $match['path']])) }}" class="font-mono text-sm text-brand-bold hover:underline">
                            {{ $changeset->shortRevision() }}
                        </a>
                        <span class="text-xs text-neutral-500">{{ $changeset->committer }} — {{ \App\Support\Format\DateTimes::dateTime($changeset->committed_on) }}</span>
                        @if ($match['path'] !== $this->path)
                            <span class="text-xs text-neutral-500 font-mono">({{ $match['path'] }})</span>
                        @endif
                    </div>
                    <div class="prose prose-sm mt-1 max-w-none text-neutral-800">{{ $changeset->commentsHtml() }}</div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
