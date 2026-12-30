<?php

use App\Models\Issue;
use App\Models\IssueImport;
use App\Models\Project;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public Project $project;

    public IssueImport $import;

    public function mount(Project $project, IssueImport $import): void
    {
        $this->authorize('create', [Issue::class, $project]);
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
    <h1 class="text-xl font-semibold text-neutral-900 mb-6">{{ $project->name }} — {{ __('CSVインポート状況') }}</h1>

    <x-import-progress :import="$import">
        <a href="{{ route('issues.index', $project) }}" class="mt-4 btn btn-primary">
            {{ __('課題一覧へ') }}
        </a>
    </x-import-progress>
</div>
