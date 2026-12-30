{{--
    The search form of the project search and the site-wide one: the
    query and the options SearchesProjects gives the component. The slot
    holds the checkboxes that choose where to search.
--}}
@props(['placeholder'])
<form wire:submit="search" class="mb-6 space-y-3">
    <div class="flex gap-2">
        <input type="text" wire:model="query" placeholder="{{ $placeholder }}"
            class="block w-full max-w-md rounded-md border-neutral-300 shadow-sm sm:text-sm">
        <button type="submit" class="btn btn-primary">
            {{ __('検索') }}
        </button>
    </div>
    <div class="flex flex-wrap gap-4 text-sm text-neutral-700">
        <label class="flex items-center gap-1.5">
            <input type="checkbox" wire:model="allWords" class="rounded border-neutral-300">
            {{ __('すべての単語を含む') }}
        </label>
        <label class="flex items-center gap-1.5">
            <input type="checkbox" wire:model="titlesOnly" class="rounded border-neutral-300">
            {{ __('タイトルのみ') }}
        </label>
        <label class="flex items-center gap-1.5">
            <input type="checkbox" wire:model="openIssuesOnly" class="rounded border-neutral-300">
            {{ __('オープンな課題のみ') }}
        </label>
        <span class="flex items-center gap-3" data-attachment-search>
            {{ __('添付ファイル:') }}
            <label class="flex items-center gap-1"><input type="radio" wire:model="attachments" value="0"> {{ __('検索しない') }}</label>
            <label class="flex items-center gap-1"><input type="radio" wire:model="attachments" value="1"> {{ __('一緒に検索') }}</label>
            <label class="flex items-center gap-1"><input type="radio" wire:model="attachments" value="only"> {{ __('添付のみ') }}</label>
        </span>
        {{ $slot }}
    </div>
</form>
