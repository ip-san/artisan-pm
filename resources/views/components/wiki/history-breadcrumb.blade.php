{{--
    The way back from a page that shows one of a wiki page's versions:
    links to the page itself and to its history.
--}}
@props(['project', 'wikiPage'])
<p class="mb-2 text-sm text-neutral-500">
    <a href="{{ route('wiki.show', [$project, $wikiPage]) }}" class="text-brand-bold hover:underline">
        {{ $wikiPage->title }}
    </a>
    —
    <a href="{{ route('wiki.history', [$project, $wikiPage]) }}" class="text-brand-bold hover:underline">
        {{ __('履歴') }}
    </a>
</p>
