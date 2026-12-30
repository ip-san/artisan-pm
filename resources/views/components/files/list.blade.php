{{--
    The files of one section of the files page (the project's own, or one
    version's), in the order given. keyPrefix keeps the rows' wire:key
    apart between sections; editable lets the viewer change descriptions.
--}}
@props(['files', 'keyPrefix', 'editable' => false])
<ul class="divide-y divide-neutral-100">
    @forelse ($files as $media)
        <li class="px-4 py-2 text-sm" wire:key="{{ $keyPrefix }}-{{ $media->id }}">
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
                </span>
            </div>
            <x-attachment-description :media="$media" :editable="$editable" />
        </li>
    @empty
        <li class="px-4 py-3 text-sm text-neutral-500">{{ __('ファイルはありません。') }}</li>
    @endforelse
</ul>
