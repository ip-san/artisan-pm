{{--
    A webhook form's event checkboxes and its "active" switch, bound to
    the component's events and is_active.
--}}
<div>
    <span class="mb-2 block text-sm font-medium text-neutral-700">{{ __('イベント') }}</span>
    <div class="flex flex-wrap gap-3">
        @foreach (\App\Enums\WebhookEvent::cases() as $event)
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="events" value="{{ $event->value }}" class="rounded border-neutral-300">
                {{ $event->value }}
            </label>
        @endforeach
    </div>
    @error('events') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
</div>

<label class="flex items-center gap-2 text-sm text-neutral-700">
    <input type="checkbox" wire:model="is_active" class="rounded border-neutral-300">
    {{ __('有効にする') }}
</label>
