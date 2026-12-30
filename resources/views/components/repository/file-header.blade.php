{{--
    The heading of a page about one file of a repository: the way back to
    the repository and to the file itself, then the page's title.
--}}
@props(['repository', 'path', 'title'])
<div class="mb-6">
    <p class="text-sm text-neutral-500">
        <a href="{{ route($repository->routeName('repository.index'), $repository->routeParameters()) }}" class="text-brand-bold hover:underline">{{ __('リポジトリ') }}</a>
        /
        <a href="{{ route($repository->routeName('repository.entry'), $repository->routeParameters(['path' => $path])) }}" class="text-brand-bold hover:underline">
            {{ $path }}
        </a>
    </p>
    <h1 class="text-xl font-semibold text-neutral-900 font-mono">{{ $title }}</h1>
</div>
