<?php

use App\Concerns\DescribesAttachments;
use App\Models\CustomField;
use App\Models\Document;
use App\Models\Project;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    use DescribesAttachments;

    public Project $project;

    public Document $document;

    public function mount(Project $project, Document $document): void
    {
        $this->authorize('view', $document);

        $this->project = $project;
        $this->document = $document->load('category');

        $this->fillAttachmentDescriptions();
    }

    /**
     * @return Collection<int, array{field: CustomField, value: mixed}>
     */
    #[Computed]
    public function customFieldDisplayValues(): Collection
    {
        return $this->document->relevantCustomFields()->map(fn (CustomField $field) => [
            'field' => $field,
            'value' => $field->multiple
                ? $this->document->customFieldValues->where('custom_field_id', $field->id)->map(fn ($v) => $v->displayValue())->join(', ')
                : $this->document->customDisplayValue($field),
        ]);
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->document);

        $this->document->delete();

        $this->redirect(route('documents.index', $this->project), navigate: true);
    }

    protected function attachmentOwner(): Document
    {
        return $this->document;
    }
}; ?>

<div class="max-w-2xl">
    <div class="flex items-start justify-between mb-4">
        <div>
            <h1 class="text-xl font-semibold text-neutral-900">{{ $document->title }}</h1>
            @if ($document->category)
                <span class="mt-1 inline-block rounded bg-neutral-100 px-2 py-0.5 text-xs text-neutral-600">{{ $document->category->name }}</span>
            @endif
        </div>
        <div class="flex gap-2">
            @can('update', $document)
                <a href="{{ route('documents.edit', [$project, $document]) }}"
                    class="btn btn-secondary">
                    {{ __('編集') }}
                </a>
            @endcan
            @can('delete', $document)
                <button wire:click="delete" wire:confirm="{{ __('この文書を削除しますか?') }}"
                    class="btn btn-danger-outline">
                    {{ __('削除') }}
                </button>
            @endcan
        </div>
    </div>

    @if ($document->description)
        <div class="rounded-md border border-neutral-200 bg-surface p-4 mb-4">
            <p class="whitespace-pre-line text-sm text-neutral-800">{{ $document->description }}</p>
        </div>
    @endif

    @if ($this->customFieldDisplayValues->isNotEmpty())
        <div class="grid grid-cols-2 gap-x-6 gap-y-2 rounded-md border border-neutral-200 bg-surface p-4 text-sm mb-4">
            @foreach ($this->customFieldDisplayValues as $entry)
                <div>
                    <span class="text-neutral-500">{{ $entry['field']->name }}:</span>
                    <x-custom-field-value :field="$entry['field']" :value="$entry['value']" />
                </div>
            @endforeach
        </div>
    @endif

    @php $attachments = $document->attachments(); @endphp
    <h2 class="text-sm font-semibold text-neutral-900 mb-2">{{ __('添付ファイル') }}<x-attachment-bulk-links :container="$document" :count="$attachments->count()" /></h2>
    <ul class="space-y-1">
        @forelse ($attachments as $media)
            <li class="text-sm" wire:key="document-attachment-{{ $media->id }}">
                <div class="flex items-center gap-2">
                    <x-attachment-thumbnail :media="$media" />
                    <a href="{{ route('attachments.show', $media) }}" target="_blank" rel="noopener noreferrer" class="text-brand-bold hover:underline">
                        {{ $media->file_name }}
                    </a>
                    <span class="text-neutral-500">({{ $media->human_readable_size }})</span>
                    <x-download-count :media="$media" />
<x-attachment-preview-link :media="$media" />
                </div>
                @can('update', $document)
                    <div class="mt-1 flex items-center gap-2">
                        <input type="text" wire:model="attachmentDescriptions.{{ $media->id }}" placeholder="{{ __('説明(任意)') }}"
                            class="block w-full rounded-md border-neutral-300 text-xs shadow-sm">
                        <button wire:click="updateAttachmentDescription({{ $media->id }})"
                            class="shrink-0 text-xs text-brand-bold hover:underline">{{ __('保存') }}</button>
                    </div>
                @elseif ($media->getCustomProperty('description'))
                    <p class="mt-1 text-xs text-neutral-500">{{ $media->getCustomProperty('description') }}</p>
                @endcan
            </li>
        @empty
            <li class="text-sm text-neutral-500">{{ __('添付ファイルはありません。') }}</li>
        @endforelse
    </ul>
</div>
