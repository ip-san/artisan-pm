<?php

use App\Concerns\BrowsesActivity;
use App\Models\Project;
use App\Models\User;
use App\Support\Issues\SubprojectScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    use BrowsesActivity;

    public Project $project;

    // Matches Redmine's with_subprojects param on ActivitiesController#index:
    // without the parameter it follows display_subprojects_issues (set in
    // mount()).
    #[Url]
    public bool $withSubprojects = false;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);

        $this->project = $project;

        if (! request()->has('withSubprojects')) {
            $this->withSubprojects = SubprojectScope::enabled();
        }

        $this->openActivityFeed();
    }

    /**
     * Redmine's activity_authors_options_for_select: "<< me >>" plus the
     * project's active members, sorted by name.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function authorOptions(): array
    {
        $options = [];

        if (auth()->user() !== null) {
            $options[auth()->id()] = __('<< 自分 >>');
        }

        return $options + User::nameOptions($this->project->users()->where('status', \App\Enums\UserStatus::Active)->get());
    }

    /**
     * This project alone, or this project plus every descendant the viewer
     * can also see — same _lft/_rgt range query search/index.blade.php's
     * own searchableProjects() already uses for its "include subprojects"
     * toggle.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function scopedProjects(): Collection
    {
        if (! $this->withSubprojects) {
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
     * @return Collection<int, \App\Support\Activity\ActivityEntry>
     */
    #[Computed]
    public function entries(): Collection
    {
        [$from, $to] = $this->activityPeriod();
        $activeProviders = $this->activeProviders();

        $entries = $this->scopedProjects
            ->flatMap(fn (Project $project) => $activeProviders
                ->flatMap(fn ($provider) => $provider->entries($project, auth()->user(), $from, $to)));

        if ($this->author !== null) {
            $entries = $entries->filter(fn ($entry) => $entry->authorId === $this->author->id);
        }

        return $entries->sortByDesc('occurredAt')->values();
    }

    public function applyFilters(): void
    {
        $this->rememberActivityScope();

        unset($this->scopedProjects, $this->entries, $this->groupedEntries);
    }
}; ?>

<div>
    <div class="mb-6 flex items-center justify-between">
        <h1 class="text-xl font-semibold text-neutral-900">
            {{ $this->author !== null ? __(':project — :user の活動', ['project' => $project->name, 'user' => $this->author->displayName()]) : __(':project — 活動', ['project' => $project->name]) }}
        </h1>
        <a href="{{ route('activity.atom', [$project, 'key' => auth()->user()?->atomKey(), 'userId' => $userId]) }}" class="text-xs text-warning-bolder hover:underline">Atom</a>
    </div>

    <div class="mb-6 flex flex-wrap items-end gap-4 rounded-md border border-neutral-200 bg-surface p-4">
        <div>
            <label for="field-from" class="block text-sm font-medium text-neutral-700">{{ __('開始日') }}</label>
            <input id="field-from" type="date" wire:model="from" class="mt-1 block rounded-md border-neutral-300 text-sm">
        </div>
        <div>
            <label for="field-to" class="block text-sm font-medium text-neutral-700">{{ __('終了') }}</label>
            <input id="field-to" type="date" wire:model="to" class="mt-1 block rounded-md border-neutral-300 text-sm">
        </div>
        <div>
            <label for="field-userId" class="block text-sm font-medium text-neutral-700">{{ __('ユーザー') }}</label>
            <select id="field-userId" wire:model="userId" class="mt-1 block rounded-md border-neutral-300 text-sm">
                <option value="">{{ __('すべて') }}</option>
                @foreach ($this->authorOptions as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap gap-3">
            @foreach ($this->providers as $provider)
                <label class="flex items-center gap-1 text-sm text-neutral-700">
                    <input type="checkbox" wire:model="activeTypes" value="{{ $provider->type() }}" class="rounded border-neutral-300">
                    {{ $provider->label() }}
                </label>
            @endforeach
        </div>
        <label class="flex items-center gap-1 text-sm text-neutral-700">
            <input type="checkbox" wire:model="withSubprojects" class="rounded border-neutral-300">
            {{ __('サブプロジェクトを含む') }}
        </label>
        <button wire:click="applyFilters" class="btn btn-primary">
            {{ __('適用') }}
        </button>
    </div>

    @forelse ($this->groupedEntries as $date => $dayEntries)
        <div wire:key="activity-day-{{ $date }}" class="mb-6">
            <h2 class="mb-2 text-sm font-semibold text-neutral-900">{{ \App\Support\Format\DateTimes::date($date) }}</h2>
            <ul class="space-y-2">
                @foreach ($dayEntries as $entry)
                    <li wire:key="activity-{{ $entry->type }}-{{ $entry->url }}-{{ $entry->occurredAt->timestamp }}"
                        class="rounded-md border border-neutral-200 bg-surface p-3">
                        <span class="mr-2 rounded bg-neutral-100 px-2 py-0.5 text-xs text-neutral-600">
                            {{ $this->providerLabels[$entry->type] ?? $entry->type }}
                        </span>
                        <a href="{{ $entry->url }}" class="text-brand-bold hover:underline">{{ $entry->title }}</a>
                        @if ($entry->authorName)
                            <span class="text-sm text-neutral-500">— {{ $entry->authorName }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <p class="text-sm text-neutral-500">{{ __('この期間の活動はありません。') }}</p>
    @endforelse
</div>
