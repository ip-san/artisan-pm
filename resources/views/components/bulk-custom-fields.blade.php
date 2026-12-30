{{--
    The custom fields of a bulk edit form, each left alone unless given a
    value. Binds to the component's bulkCustomFieldValues array;
    scopedOptions gives the choices of a field whose choices depend on
    the project (a user or version field).
--}}
@props(['fields', 'scopedOptions'])
@if ($fields->isNotEmpty())
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3" data-bulk-custom-fields>
        @foreach ($fields as $field)
            <div wire:key="bulk-cf-{{ $field->id }}">
                <label class="block text-xs font-medium text-neutral-700">{{ $field->name }}</label>
                @if ($field->format() instanceof \App\CustomFields\Formats\ProjectScopedFormat)
                    <select wire:model="bulkCustomFieldValues.{{ $field->id }}" class="mt-1 block w-full rounded-md border-neutral-300 text-sm">
                        <option value="">{{ __('変更なし') }}</option>
                        @foreach ($scopedOptions($field) as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                @elseif (in_array($field->field_format, [\App\Enums\CustomFieldFormat::List, \App\Enums\CustomFieldFormat::Enumeration, \App\Enums\CustomFieldFormat::Bool], true))
                    <select wire:model="bulkCustomFieldValues.{{ $field->id }}" class="mt-1 block w-full rounded-md border-neutral-300 text-sm">
                        <option value="">{{ __('変更なし') }}</option>
                        @if ($field->field_format === \App\Enums\CustomFieldFormat::Bool)
                            <option value="1">{{ __('はい') }}</option>
                            <option value="0">{{ __('いいえ') }}</option>
                        @else
                            @foreach ($field->format()->options($field) as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        @endif
                    </select>
                @else
                    <input type="text" wire:model="bulkCustomFieldValues.{{ $field->id }}" placeholder="{{ __('変更なし') }}" class="mt-1 block w-full rounded-md border-neutral-300 text-sm">
                @endif
                @error("bulkCustomFieldValues.{$field->id}") <p class="mt-1 text-xs text-danger-bolder">{{ $message }}</p> @enderror
            </div>
        @endforeach
    </div>
@endif
