{{--
    A list of news items. Given the project they all belong to, the items
    link into it; without one (the site-wide list) each item names its own
    project first.
--}}
@props(['items', 'project' => null])
<ul class="divide-y divide-neutral-200 rounded-md border border-neutral-200 bg-surface">
    @forelse ($items as $item)
        <li wire:key="news-{{ $item->id }}" class="px-4 py-3">
            @if ($project === null)
                <p class="text-xs text-neutral-500">
                    <a href="{{ route('projects.show', $item->project) }}" class="text-brand-bold hover:underline">{{ $item->project->name }}</a>
                </p>
            @endif
            <a href="{{ route('news.show', [$project ?? $item->project, $item]) }}" class="font-medium text-brand-bold hover:underline">
                {{ $item->title }}
            </a>
            @if ($item->summary)
                <p class="text-sm text-neutral-600">{{ $item->summary }}</p>
            @endif
            <p class="mt-1 text-xs text-neutral-500">
                {{ $item->author->displayName() }} — {{ \App\Support\Format\DateTimes::dateTime($item->created_at) }}
                — {{ __('コメント:count件', ['count' => $item->comments_count]) }}
            </p>
        </li>
    @empty
        <li class="px-4 py-6 text-center text-sm text-neutral-500">{{ __('お知らせがありません。') }}</li>
    @endforelse
</ul>
