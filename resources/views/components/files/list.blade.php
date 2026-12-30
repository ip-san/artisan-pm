{{--
    The files of one section of the files page (the project's own, or one
    version's), in the order given. keyPrefix keeps the rows' wire:key
    apart between sections; editable lets the viewer change descriptions.
--}}
@props(['files', 'keyPrefix', 'editable' => false])
<ul class="divide-y divide-neutral-100">
    @forelse ($files as $media)
        <li class="px-4 py-2 text-sm" wire:key="{{ $keyPrefix }}-{{ $media->id }}">
            <x-attachment-row :media="$media" />
            <x-attachment-description :media="$media" :editable="$editable" />
        </li>
    @empty
        <li class="px-4 py-3 text-sm text-neutral-500">{{ __('ファイルはありません。') }}</li>
    @endforelse
</ul>
