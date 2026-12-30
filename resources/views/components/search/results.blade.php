{{--
    The outcome of a search for a query: the hit count and one page of the
    hits. The caller shows it only once there is a query, so a blank form
    runs no search.
--}}
@props(['query', 'results', 'pagedResults', 'typeLabels'])
@if ($results->isEmpty())
    <p class="text-sm text-neutral-500">{{ __('「:query」に一致する結果が見つかりませんでした。', ['query' => $query]) }}</p>
@else
    <p class="mb-4 text-sm text-neutral-500">{{ __(':count件の結果', ['count' => $results->count()]) }}</p>
    <ul class="space-y-3">
        @foreach ($pagedResults as $result)
            <li wire:key="result-{{ $result->type }}-{{ $result->url }}" class="rounded-md border border-neutral-200 bg-surface p-4">
                <span class="mr-2 rounded bg-neutral-100 px-2 py-0.5 text-xs text-neutral-600">
                    {{ $typeLabels[$result->type] ?? $result->type }}
                </span>
                <a href="{{ $result->url }}" class="font-medium text-brand-bold hover:underline">{{ $result->title }}</a>
                @if ($result->excerpt)
                    <p class="mt-1 text-sm text-neutral-600">{{ $result->excerpt }}</p>
                @endif
                <p class="mt-1 text-xs text-neutral-500">{{ \App\Support\Format\DateTimes::dateTime($result->updatedAt) }}</p>
            </li>
        @endforeach
    </ul>
    <div class="mt-4">{{ $pagedResults->links() }}</div>
@endif
