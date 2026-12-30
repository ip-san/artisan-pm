<?php

use App\Models\User;
use App\Models\UserImport;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public UserImport $import;

    public function mount(UserImport $import): void
    {
        $this->authorize('create', User::class);

        $this->import = $import;
    }

    public function refresh(): void
    {
        $this->import->refresh();
    }
}; ?>

<div class="max-w-2xl">
    <h1 class="text-xl font-semibold text-neutral-900 mb-6">{{ __('ユーザーCSVインポート状況') }}</h1>

    <x-import-progress :import="$import">
        <a href="{{ route('users.index') }}" class="mt-4 btn btn-primary">{{ __('ユーザー一覧へ') }}</a>
    </x-import-progress>
</div>
