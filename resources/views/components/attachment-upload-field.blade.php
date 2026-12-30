{{--
    The "attach files" field of a form: a multi-file input bound to the
    component's newAttachments, and under it the files the record being
    edited already has (none for a new record).
--}}
@props(['record'])
@php $existingAttachments = $record?->attachments(); @endphp
<div>
    <label for="field-newAttachments" class="block text-sm font-medium text-neutral-700">{{ __('添付ファイル') }}</label>
    <input id="field-newAttachments" type="file" wire:model="newAttachments" multiple
        class="mt-1 block w-full text-sm text-neutral-700">
    @error('newAttachments.*') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror

    @if ($existingAttachments?->isNotEmpty())
        <ul class="mt-2 space-y-1">
            @foreach ($existingAttachments as $media)
                <li class="text-sm text-neutral-600">{{ $media->file_name }} ({{ $media->human_readable_size }})</li>
            @endforeach
        </ul>
    @endif
</div>
