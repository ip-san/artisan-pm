{{--
    The description of a listed attachment (Redmine's Attachment#description):
    an input with a save button for whoever may edit it, the text itself
    for everyone else. The input binds to the component's
    attachmentDescriptions array; saveAction names the action the button
    calls when it is not updateAttachmentDescription(<media id>).
--}}
@props(['media', 'editable', 'saveAction' => null])
@if ($editable)
    <div class="mt-1 flex items-center gap-2">
        <input type="text" wire:model="attachmentDescriptions.{{ $media->id }}" placeholder="{{ __('説明(任意)') }}"
            class="block w-full rounded-md border-neutral-300 text-xs shadow-sm">
        <button wire:click="{{ $saveAction ?? 'updateAttachmentDescription('.$media->id.')' }}"
            class="shrink-0 text-xs text-brand-bold hover:underline">{{ __('保存') }}</button>
    </div>
@elseif ($media->getCustomProperty('description'))
    <p class="mt-1 text-xs text-neutral-500">{{ $media->getCustomProperty('description') }}</p>
@endif
