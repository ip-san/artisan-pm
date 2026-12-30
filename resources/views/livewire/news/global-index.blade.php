<?php

use App\Concerns\SelectsPageSize;
use App\Models\News;
use App\Models\Project;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use SelectsPageSize;
    use WithPagination;

    public function mount(): void
    {
        $this->authorize('viewAnyGlobally', News::class);
    }

    /**
     * Matches Redmine's NewsController#index with no project_id — every
     * news item across every project the current user can view_news in,
     * newest first. Visibility (permission, module enabled, project not
     * archived/closed, ...) isn't expressible as a single SQL WHERE
     * clause, but it's a per-PROJECT decision, so it's resolved once per
     * project that has news at all — pagination then happens in SQL
     * rather than loading every news row to reject most of them.
     *
     * @return LengthAwarePaginator<int, News>
     */
    #[Computed]
    public function newsItems(): LengthAwarePaginator
    {
        $visibleProjectIds = Project::query()
            ->whereIn('id', News::query()->distinct()->pluck('project_id'))
            ->get()
            ->filter(fn (Project $project) => Gate::allows('viewAny', [News::class, $project]))
            ->pluck('id');

        return News::query()
            ->whereIn('project_id', $visibleProjectIds)
            ->with(['author', 'project'])
            ->withCount('comments')
            ->latest()
            ->paginate($this->pageSize(10));
    }
}; ?>

<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold text-neutral-900">{{ __('お知らせ') }}</h1>
        <a href="{{ route('news.global-atom', ['key' => auth()->user()?->atomKey()]) }}" class="text-xs text-warning-bolder hover:underline">Atom</a>
    </div>

    <x-news.list :items="$this->newsItems" />

    <div class="mt-4">
        <div class="mt-2 flex justify-end"><x-per-page-select :selected="$this->newsItems->perPage()" :total="$this->newsItems->total()" /></div>
        {{ $this->newsItems->links() }}
    </div>
</div>
