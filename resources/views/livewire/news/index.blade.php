<?php

use App\Concerns\SelectsPageSize;
use App\Models\News;
use App\Models\Project;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use SelectsPageSize;
    use WithPagination;

    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('viewAny', [News::class, $project]);

        $this->project = $project;
    }

    /**
     * @return LengthAwarePaginator<int, News>
     */
    #[Computed]
    public function newsItems(): LengthAwarePaginator
    {
        return $this->project->news()->with('author')->withCount('comments')->latest()->paginate($this->pageSize(10));
    }
}; ?>

<div>
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-xl font-semibold text-neutral-900">{{ $project->name }} — {{ __('お知らせ') }}</h1>
        <div class="flex items-center gap-3">
            <a href="{{ route('news.atom', [$project, 'key' => auth()->user()?->atomKey()]) }}" class="text-xs text-warning-bolder hover:underline">Atom</a>
            @can('create', [News::class, $project])
                <a href="{{ route('news.create', $project) }}"
                    class="btn btn-primary">
                    {{ __('新規お知らせ') }}
                </a>
            @endcan
        </div>
    </div>

    <x-news.list :items="$this->newsItems" :project="$project" />

    <div class="mt-2 flex justify-end"><x-per-page-select :selected="$this->newsItems->perPage()" :total="$this->newsItems->total()" /></div>
    {{ $this->newsItems->links() }}
</div>
