{{--
    One row of an import form's column mapping: the target field's label
    and a select of the CSV's header columns, bound to the component's
    mapping.<field>.
--}}
@props(['field', 'label', 'headers'])
<div {{ $attributes->class('grid grid-cols-2 items-center gap-3') }}>
    <label for="field-mapping-{{ $field }}" class="text-sm text-neutral-700">{{ $label }}</label>
    <select id="field-mapping-{{ $field }}" wire:model="mapping.{{ $field }}" class="block w-full rounded-md border-neutral-300 text-sm">
        <option value="">{{ __('(マッピングしない)') }}</option>
        @foreach ($headers as $header)
            <option value="{{ $header }}">{{ $header }}</option>
        @endforeach
    </select>
</div>
