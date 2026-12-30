<?php

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\TimeEntryImport;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public Project $project;

    public TimeEntryImport $import;

    public function mount(Project $project, TimeEntryImport $import): void
    {
        $this->authorize('create', [TimeEntry::class, $project]);
        abort_unless($import->project_id === $project->id, 404);

        $this->project = $project;
        $this->import = $import;
    }

    public function refresh(): void
    {
        $this->import->refresh();
    }
}; ?>

<div class="max-w-2xl">
    <h1 class="text-xl font-semibold text-neutral-900 mb-6">{{ $project->name }} — {{ __('工数CSVインポート状況') }}</h1>

    <x-import-progress :import="$import">
        <a href="{{ route('time-entries.index', $project) }}" class="mt-4 btn btn-primary">
            {{ __('工数一覧へ') }}
        </a>
    </x-import-progress>
</div>
