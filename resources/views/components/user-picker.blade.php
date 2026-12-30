{{--
    A type-to-search user field: the text input bound to the component's
    userSearch, the dropdown of matching users (each picks itself through
    selectUser) and the selectedUserId error.
--}}
@props(['showDropdown', 'candidates', 'disabled' => false])
<div {{ $attributes->class('relative') }}>
    <label class="block text-sm font-medium text-neutral-700">{{ __('ユーザー') }}</label>
    <input type="text" wire:model.live.debounce.300ms="userSearch" @disabled($disabled)
        placeholder="{{ __('名前またはメールアドレスで検索') }}" autocomplete="off"
        class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
    @if ($showDropdown)
        <ul class="absolute z-10 mt-1 w-full rounded-md border border-neutral-200 bg-surface shadow-lg">
            @forelse ($candidates as $candidate)
                <li wire:key="user-candidate-{{ $candidate->id }}">
                    <button type="button" wire:click="selectUser({{ $candidate->id }})"
                        class="block w-full px-3 py-2 text-left text-sm text-neutral-700 hover:bg-neutral-50">
                        {{ $candidate->displayName() }} ({{ $candidate->email }})
                    </button>
                </li>
            @empty
                <li class="px-3 py-2 text-sm text-neutral-500">{{ __('該当するユーザーがいません。') }}</li>
            @endforelse
        </ul>
    @endif
    @error('selectedUserId') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
</div>
