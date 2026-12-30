{{--
    The watchers of a news item, forum topic or wiki page as chips, each
    removable when canDelete, and below them the member search that adds
    one when canAdd. Binds to what ManagesWatchers gives the component
    (watcherSearch, pickWatcher(), removeWatcher()). The caller decides
    whether the list shows at all; its attributes land on the heading.
--}}
@props(['watchers', 'canDelete', 'canAdd', 'search', 'candidates'])
<h2 {{ $attributes->class('text-sm font-semibold text-neutral-900 mb-2') }}>{{ __('ウォッチャー (:count)', ['count' => $watchers->count()]) }}</h2>
<ul class="mb-3 flex flex-wrap gap-2">
    @foreach ($watchers as $watcher)
        <li class="flex items-center gap-1 rounded-full bg-neutral-100 px-2.5 py-1 text-xs text-neutral-700">
            {{ $watcher->user->displayName() }}
            @if ($canDelete)
                <button wire:click="removeWatcher({{ $watcher->user_id }})" class="text-neutral-500 hover:text-danger-bolder" title="{{ __('ウォッチャーから削除') }}">×</button>
            @endif
        </li>
    @endforeach
</ul>

@if ($canAdd)
    @if ($search !== '' || $candidates->isNotEmpty())
        <div class="mb-4  relative" data-watcher-search>
            <input type="text" wire:model.live.debounce.250ms="watcherSearch" placeholder="{{ __('ウォッチャーを追加(名前・メールで検索)...') }}"
                class="block w-72 rounded-md border-neutral-300 shadow-sm text-sm">
            <ul class="mt-1 max-h-48 w-72 overflow-y-auto rounded-md border border-neutral-200 bg-surface text-sm shadow-sm">
                @foreach ($candidates as $candidate)
                    <li wire:key="watcher-candidate-{{ $candidate->id }}">
                        <button type="button" wire:click="pickWatcher({{ $candidate->id }})" class="block w-full px-3 py-1.5 text-left text-neutral-700 hover:bg-neutral-100">
                            {{ $candidate->displayName() }} <span class="text-xs text-neutral-500">{{ $candidate->email }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
        @error('newWatcherId') <p class="-mt-2 mb-4 text-sm text-danger-bolder">{{ $message }}</p> @enderror
    @endif
@endif
