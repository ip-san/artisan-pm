{{--
    One attached file in a list: its thumbnail and name linking to the
    file on the left; its size, download count and preview link on the
    right, followed by the slot (the actions the page offers on it).
--}}
@props(['media'])
<div class="flex items-center justify-between">
    <span class="flex items-center gap-2">
        <x-attachment-thumbnail :media="$media" />
        <a href="{{ route('attachments.show', $media) }}" target="_blank" rel="noopener noreferrer" class="text-brand-bold hover:underline">
            {{ $media->file_name }}
        </a>
    </span>
    <span class="flex items-center gap-2">
        <span class="text-neutral-500">{{ $media->human_readable_size }}</span>
        <x-download-count :media="$media" />
        <x-attachment-preview-link :media="$media" />
        {{ $slot }}
    </span>
</div>
