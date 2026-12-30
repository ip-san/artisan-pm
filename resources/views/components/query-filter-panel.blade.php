{{--
    The filter builder in its box, with the button that applies the
    filters (the component's applyFilters) — for pages that offer nothing
    else next to it.
--}}
@props(['engine', 'activeFilterKeys', 'filterOperators'])
<div class="mb-4 rounded-md border border-neutral-200 bg-surface p-4">
    <x-query-filter-builder :engine="$engine" :active-filter-keys="$activeFilterKeys" :filter-operators="$filterOperators" />

    <div class="mt-3">
        <button wire:click="applyFilters" class="btn btn-primary">
            {{ __('絞り込み適用') }}
        </button>
    </div>
</div>
