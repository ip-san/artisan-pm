{{--
    The events of an activity feed, newest day first, each under its
    day's heading and labelled with its type.
--}}
@props(['groupedEntries', 'providerLabels'])
@forelse ($groupedEntries as $date => $dayEntries)
    <div wire:key="activity-day-{{ $date }}" class="mb-6">
        <h2 class="mb-2 text-sm font-semibold text-neutral-900">{{ \App\Support\Format\DateTimes::date($date) }}</h2>
        <ul class="space-y-2">
            @foreach ($dayEntries as $entry)
                <li wire:key="activity-{{ $entry->type }}-{{ $entry->url }}-{{ $entry->occurredAt->timestamp }}"
                    class="rounded-md border border-neutral-200 bg-surface p-3">
                    <span class="mr-2 rounded bg-neutral-100 px-2 py-0.5 text-xs text-neutral-600">
                        {{ $providerLabels[$entry->type] ?? $entry->type }}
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
