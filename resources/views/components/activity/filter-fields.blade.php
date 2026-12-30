{{--
    The activity feed's filter fields: the period, the author and the
    kinds of activity. Binds to the component's from, to, userId and
    activeTypes.
--}}
@props(['authorOptions', 'providers'])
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
        @foreach ($authorOptions as $id => $name)
            <option value="{{ $id }}">{{ $name }}</option>
        @endforeach
    </select>
</div>
<div class="flex flex-wrap gap-3">
    @foreach ($providers as $provider)
        <label class="flex items-center gap-1 text-sm text-neutral-700">
            <input type="checkbox" wire:model="activeTypes" value="{{ $provider->type() }}" class="rounded border-neutral-300">
            {{ $provider->label() }}
        </label>
    @endforeach
</div>
