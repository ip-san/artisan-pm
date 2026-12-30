<?php

use App\Enums\CustomFieldDefaultValueMode;
use App\Enums\CustomFieldFormat;
use App\Enums\CustomizableType;
use App\Enums\VersionStatus;
use App\Models\CustomField;
use App\Support\Issues\DoneRatioSteps;
use App\Models\CustomFieldEnumeration;
use App\Models\Project;
use App\Models\Role;
use App\Models\Tracker;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public ?CustomField $customField = null;

    public string $name = '';

    public string $field_format = '';

    public string $customized_type = '';

    public bool $is_required = false;

    public bool $multiple = false;

    public ?int $min_length = null;

    public ?int $ratio_interval = null;

    public ?int $max_length = null;

    public string $regexp = '';

    public string $default_value = '';

    public string $default_value_mode = 'fixed_date';

    public bool $searchable = false;

    public bool $is_filter = true;

    public string $description = '';

    public bool $editable = true;

    public string $possibleValuesText = '';

    /** @var array<int, int|string> roles a `user` field may pick members from (none = any) */
    public array $userRoleIds = [];

    /** Redmine's extensions_allowed for an `attachment` field (blank = the site settings only) */
    public string $extensionsAllowed = '';

    /** @var array<int, string> version statuses a `version` field offers (none = any) */
    public array $versionStatuses = [];

    /** @var array<int, array{id: ?int, name: string, active: bool, reassignTo: string}> */
    public array $enumerationOptions = [];

    /** @var array<int> */
    public array $trackerIds = [];

    /** @var array<int> */
    public array $projectIds = [];

    /** @var array<int> */
    /** Redmine offers visibility by role for these field types only. */
    private const array ROLE_VISIBILITY_TYPES = ['issue', 'time_entry', 'project', 'version'];

    public array $roleIds = [];

    /** 'all' roles, or 'roles': only the chosen ones, and with none chosen, administrators only. */
    public string $visibleTo = 'all';

    public function mount(?CustomField $customField = null): void
    {
        if ($customField?->exists) {
            $this->authorize('update', $customField);

            $this->customField = $customField;
            $this->name = $customField->name;
            $this->field_format = $customField->field_format->value;
            $this->customized_type = $customField->customized_type->value;
            $this->is_required = $customField->is_required;
            $this->multiple = $customField->multiple;
            $this->min_length = $customField->min_length;
            $this->ratio_interval = $customField->ratio_interval;
            $this->max_length = $customField->max_length;
            $this->regexp = (string) $customField->regexp;
            $this->default_value = (string) $customField->default_value;
            $this->default_value_mode = $customField->default_value_mode?->value ?? 'fixed_date';
            $this->searchable = $customField->searchable;
            $this->is_filter = $customField->is_filter;
            $this->description = (string) $customField->description;
            $this->editable = $customField->editable;
            $this->possibleValuesText = implode("\n", $customField->possible_values ?? []);
            $this->userRoleIds = $customField->format_options['user_role'] ?? [];
            $this->versionStatuses = $customField->format_options['version_status'] ?? [];
            $this->extensionsAllowed = (string) ($customField->format_options['extensions_allowed'] ?? '');
            $this->enumerationOptions = $customField->enumerationOptions
                ->map(fn (CustomFieldEnumeration $option) => [
                    'id' => $option->id,
                    'name' => $option->name,
                    'active' => $option->active,
                    'reassignTo' => '',
                ])
                ->all();
            $this->trackerIds = $customField->trackers->pluck('id')->all();
            $this->projectIds = $customField->projects->pluck('id')->all();
            $this->roleIds = $customField->roles->pluck('id')->all();
            $this->visibleTo = $customField->isVisibleToAllRoles() ? 'all' : 'roles';
        } else {
            $this->authorize('create', CustomField::class);

            $this->customized_type = CustomizableType::Issue->value;
        }
    }

    public function isForIssues(): bool
    {
        return $this->customized_type === CustomizableType::Issue->value;
    }

    #[Computed]
    public function trackers(): Collection
    {
        return Tracker::query()->orderBy('position')->get();
    }

    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->orderBy('name')->get();
    }

    #[Computed]
    public function roles(): Collection
    {
        return Role::query()->givable()->get();
    }

    public function addEnumerationOption(): void
    {
        $this->enumerationOptions[] = ['id' => null, 'name' => '', 'active' => true, 'reassignTo' => ''];
    }

    public function removeEnumerationOption(int $index): void
    {
        unset($this->enumerationOptions[$index]);
        $this->enumerationOptions = array_values($this->enumerationOptions);
    }

    /**
     * Deletes a persisted option immediately (not deferred to save());
     * the reassign-or-clear semantics live on
     * CustomFieldEnumeration::deleteAndReassign().
     */
    public function deleteEnumerationOption(int $index): void
    {
        $option = $this->enumerationOptions[$index] ?? null;

        if ($option === null || $option['id'] === null) {
            $this->removeEnumerationOption($index);

            return;
        }

        $enumeration = CustomFieldEnumeration::find($option['id']);

        if ($enumeration === null) {
            $this->removeEnumerationOption($index);

            return;
        }

        $enumeration->deleteAndReassign($option['reassignTo'] !== '' ? (int) $option['reassignTo'] : null);

        $this->removeEnumerationOption($index);
    }

    public function moveEnumerationOptionUp(int $index): void
    {
        $this->swapEnumerationOptions($index, $index - 1);
    }

    public function moveEnumerationOptionDown(int $index): void
    {
        $this->swapEnumerationOptions($index, $index + 1);
    }

    /**
     * Persists immediately via Sortable's swapOrderWithModel() (like
     * deleteEnumerationOption() above, not deferred to save()), then
     * mirrors the swap into the in-memory array so the row order the
     * form displays stays in sync without a full reload. Only ever
     * called with adjacent indexes from the up/down buttons, which only
     * render for persisted options — an unsaved new row (id === null)
     * has no position of its own to swap.
     */
    private function swapEnumerationOptions(int $index, int $targetIndex): void
    {
        $option = $this->enumerationOptions[$index] ?? null;
        $target = $this->enumerationOptions[$targetIndex] ?? null;

        if ($option === null || $target === null || $option['id'] === null || $target['id'] === null) {
            return;
        }

        $enumeration = CustomFieldEnumeration::find($option['id']);
        $targetEnumeration = CustomFieldEnumeration::find($target['id']);

        if ($enumeration === null || $targetEnumeration === null) {
            return;
        }

        $enumeration->swapOrderWithModel($targetEnumeration);

        [$this->enumerationOptions[$index], $this->enumerationOptions[$targetIndex]] = [$target, $option];
    }

    /**
     * Deleting an option happens immediately via deleteEnumerationOption()
     * above, and reordering happens immediately via the move methods
     * above, so this only ever adds new rows or updates existing ones —
     * name and active flag for persisted options, name/active/position
     * for brand new ones (position is simply insertion order, appended
     * after whatever's already there).
     */
    private function saveEnumerationOptions(): void
    {
        assert($this->customField instanceof CustomField);

        foreach ($this->enumerationOptions as $position => $option) {
            $name = trim($option['name']);

            if ($name === '') {
                continue;
            }

            if ($option['id'] !== null) {
                $this->customField->enumerationOptions()->where('id', $option['id'])->update([
                    'name' => $name,
                    'active' => (bool) $option['active'],
                ]);
            } else {
                $this->customField->enumerationOptions()->create([
                    'name' => $name,
                    'active' => (bool) $option['active'],
                    'position' => $position + 1,
                ]);
            }
        }
    }

    public function save(): void
    {
        // customized_type and field_format are both fixed at creation and
        // never re-submitted from the edit form's (disabled) selectors, so
        // they're read from the existing record rather than trusted from
        // client input — the CustomField model additionally reverts any
        // format change on update as a backstop.
        $customizedType = $this->customField?->customized_type->value ?? $this->customized_type;
        $fieldFormat = $this->customField?->field_format->value ?? $this->field_format;
        $isForIssues = $customizedType === CustomizableType::Issue->value;
        $isAttachment = $fieldFormat === CustomFieldFormat::Attachment->value;

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            ...($this->customField ? [] : ['field_format' => ['required', Rule::enum(CustomFieldFormat::class)]]),
            'extensionsAllowed' => ['nullable', 'string', 'max:255'],
            'is_required' => ['boolean'],
            'multiple' => ['boolean'],
            'min_length' => ['nullable', 'integer', 'min:0'],
            'ratio_interval' => ['nullable', 'integer', Rule::in(DoneRatioSteps::INTERVALS)],
            'max_length' => ['nullable', 'integer', 'min:0'],
            'regexp' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === '' || $value === null) {
                    return;
                }

                if (@preg_match('/'.str_replace('/', '\/', $value).'/', '') === false) {
                    $fail(__('正規表現の形式が正しくありません。'));
                }
            }],
            'default_value_mode' => [Rule::in(array_map(fn (CustomFieldDefaultValueMode $m) => $m->value, CustomFieldDefaultValueMode::cases()))],
            // Matches Redmine's own branching (custom_field.rb's validate
            // callback): a date_offset default is a signed integer day
            // count, while a fixed_date (or any non-date format) default
            // goes through the field's own format validation — for date
            // that's an actual date string, so switching a field from
            // date_offset back to fixed_date can't leave a stale "7" in
            // default_value silently passing validation as a date.
            'default_value' => match (true) {
                $fieldFormat !== CustomFieldFormat::Date->value => ['nullable', 'string'],
                $this->default_value_mode === CustomFieldDefaultValueMode::DateOffset->value => ['nullable', 'integer'],
                default => ['nullable', 'date'],
            },
            'searchable' => ['boolean'],
            'is_filter' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'editable' => ['boolean'],
            'trackerIds' => $isForIssues ? ['required', 'array', 'min:1'] : ['array'],
            'trackerIds.*' => ['exists:trackers,id'],
            'projectIds' => ['array'],
            'projectIds.*' => ['exists:projects,id'],
            'userRoleIds' => ['array'],
            'userRoleIds.*' => ['exists:roles,id'],
            'versionStatuses' => ['array'],
            'versionStatuses.*' => [Rule::enum(VersionStatus::class)],
            'visibleTo' => ['required', 'in:all,roles'],
            'roleIds' => ['array'],
            'roleIds.*' => ['exists:roles,id'],
            'enumerationOptions.*.name' => ['nullable', 'string', 'max:60'],
        ]);

        $possibleValues = $fieldFormat === CustomFieldFormat::List->value
            ? array_values(array_filter(array_map('trim', explode("\n", $this->possibleValuesText))))
            : null;

        $attributes = [
            'name' => $data['name'],
            'field_format' => $fieldFormat,
            'customized_type' => $customizedType,
            'is_required' => $data['is_required'],
            // Redmine's AttachmentFormat supports none of these.
            'multiple' => $isAttachment ? false : $data['multiple'],
            'min_length' => $data['min_length'],
            // Only a progressbar field has a step; blank means the site default.
            'ratio_interval' => $fieldFormat === CustomFieldFormat::Progressbar->value ? ($data['ratio_interval'] ?? DoneRatioSteps::interval()) : null,
            'max_length' => $data['max_length'],
            'regexp' => $data['regexp'] !== '' ? $data['regexp'] : null,
            'default_value' => $data['default_value'] !== '' && $data['default_value'] !== null ? (string) $data['default_value'] : null,
            // Only meaningful for a date field — matches Redmine's own
            // CustomField#default_value_mode being read only when
            // field_format == 'date' (CustomField::defaultValue()).
            // Persisting null for every other format keeps stale mode
            // values from lingering if a field's format could ever change
            // (it can't today, but this avoids relying on that).
            'default_value_mode' => $fieldFormat === CustomFieldFormat::Date->value ? $data['default_value_mode'] : null,
            'searchable' => $isAttachment ? false : $data['searchable'],
            'is_filter' => $isAttachment ? false : $data['is_filter'],
            'description' => ($data['description'] ?? '') !== '' ? $data['description'] : null,
            'editable' => $data['editable'],
            'possible_values' => $possibleValues,
            'format_options' => match ($fieldFormat) {
                CustomFieldFormat::User->value => $data['userRoleIds'] !== [] ? ['user_role' => array_map('intval', $data['userRoleIds'])] : null,
                CustomFieldFormat::Version->value => $data['versionStatuses'] !== [] ? ['version_status' => array_values($data['versionStatuses'])] : null,
                CustomFieldFormat::Attachment->value => trim((string) $data['extensionsAllowed']) !== '' ? ['extensions_allowed' => trim((string) $data['extensionsAllowed'])] : null,
                default => null,
            },
        ];

        if ($this->customField) {
            $this->customField->update($attributes);
        } else {
            $this->customField = CustomField::create($attributes);
        }

        if ($fieldFormat === CustomFieldFormat::Enumeration->value) {
            $this->saveEnumerationOptions();
        }

        if ($isForIssues) {
            $this->customField->trackers()->sync($data['trackerIds']);
            $this->customField->projects()->sync($data['projectIds']);
        } else {
            $this->customField->trackers()->sync([]);
            $this->customField->projects()->sync([]);
        }

        // Choosing "all roles" drops the list; "only these roles" with none chosen is administrators only.
        $restricted = $data['visibleTo'] === 'roles' && in_array($this->customized_type, self::ROLE_VISIBILITY_TYPES, true);
        $this->customField->roles()->sync($restricted ? $data['roleIds'] : []);
        $this->customField->update(['restricted_to_roles' => $restricted]);

        $this->redirect(route('custom-fields.index'), navigate: true);
    }
}; ?>

<div class="max-w-xl">
    <h1 class="text-xl font-semibold text-neutral-900 mb-6">
        {{ $customField ? __('カスタムフィールドを編集') : __('新規カスタムフィールド') }}
    </h1>

    <form wire:submit="save" class="space-y-4">
        <div>
            <label for="field-name" class="block text-sm font-medium text-neutral-700">{{ __('名前') }}</label>
            <input id="field-name" type="text" wire:model="name" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
            @error('name') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="field-description" class="block text-sm font-medium text-neutral-700">{{ __('説明(任意)') }}</label>
            <textarea id="field-description" wire:model="description" rows="2" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm"></textarea>
            <p class="mt-1 text-xs text-neutral-500">{{ __('入力欄の下に補足として表示されます。') }}</p>
            @error('description') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="field-customized_type" class="block text-sm font-medium text-neutral-700">{{ __('対象') }}</label>
            @if ($customField)
                <p class="mt-1 text-sm text-neutral-900">{{ $customized_type }}{{ __('(作成後は変更できません)') }}</p>
            @else
                <select id="field-customized_type" wire:model.live="customized_type" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
                    @foreach (\App\Enums\CustomizableType::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->value }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <div>
            <label for="field-field_format" class="block text-sm font-medium text-neutral-700">{{ __('形式') }}</label>
            @if ($customField)
                <p class="mt-1 text-sm text-neutral-900">{{ $field_format }}{{ __('(作成後は変更できません)') }}</p>
            @else
                <select id="field-field_format" wire:model.live="field_format" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
                    <option value="">{{ __('選択してください') }}</option>
                    @foreach (\App\Enums\CustomFieldFormat::cases() as $format)
                        <option value="{{ $format->value }}">{{ app(\App\CustomFields\FormatRegistry::class)->get($format)->label() }}</option>
                    @endforeach
                </select>
                @error('field_format') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
            @endif
        </div>

        @if ($field_format === \App\Enums\CustomFieldFormat::List->value)
            <div>
                <label for="field-possibleValuesText" class="block text-sm font-medium text-neutral-700">{{ __('選択肢(1行に1つ)') }}</label>
                <textarea id="field-possibleValuesText" wire:model="possibleValuesText" rows="4"
                    class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm"></textarea>
            </div>
        @endif

        @if ($field_format === \App\Enums\CustomFieldFormat::User->value)
            <div>
                <span class="mb-2 block text-sm font-medium text-neutral-700">{{ __('選択できるロール(未選択=プロジェクトのメンバー全員)') }}</span>
                <div class="flex flex-wrap gap-3">
                    @foreach ($this->roles as $role)
                        <label class="flex items-center gap-2 text-sm text-neutral-700">
                            <input type="checkbox" wire:model="userRoleIds" value="{{ $role->id }}" class="rounded border-neutral-300">
                            {{ $role->name }}
                        </label>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($field_format === \App\Enums\CustomFieldFormat::Version->value)
            <div>
                <span class="mb-2 block text-sm font-medium text-neutral-700">{{ __('選択できるバージョンのステータス(未選択=すべて)') }}</span>
                <div class="flex flex-wrap gap-3">
                    @foreach (\App\Enums\VersionStatus::cases() as $status)
                        <label class="flex items-center gap-2 text-sm text-neutral-700">
                            <input type="checkbox" wire:model="versionStatuses" value="{{ $status->value }}" class="rounded border-neutral-300">
                            {{ $status->value }}
                        </label>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($field_format === \App\Enums\CustomFieldFormat::Attachment->value)
            <div>
                <label for="field-extensionsAllowed" class="block text-sm font-medium text-neutral-700">{{ __('許可する拡張子') }}</label>
                <input id="field-extensionsAllowed" type="text" wire:model="extensionsAllowed" placeholder="pdf, png, jpg" data-extensions-allowed
                    class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
                <p class="mt-1 text-xs text-neutral-500">{{ __('空欄なら添付ファイルの設定だけで判定します。') }}</p>
                @error('extensionsAllowed') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
            </div>
        @endif

        @if ($field_format === \App\Enums\CustomFieldFormat::Enumeration->value)
            <div>
                <label class="block text-sm font-medium text-neutral-700 mb-2">{{ __('選択肢(管理された一覧)') }}</label>
                <p class="mb-2 text-xs text-neutral-500">
                    {{ __('「リスト選択」と異なり、各選択肢は個別に無効化(既存の値は保持したまま新規選択肢から外す)したり、削除時に別の選択肢へ置き換えたりできます。') }}
                </p>
                <div class="space-y-2">
                    @foreach ($enumerationOptions as $index => $option)
                        <div class="flex items-center gap-2" wire:key="cf-enum-option-{{ $option['id'] ?? 'new-'.$index }}">
                            @if ($option['id'])
                                <div class="flex flex-col">
                                    <button type="button" wire:click="moveEnumerationOptionUp({{ $index }})"
                                        @if ($index === 0) disabled @endif
                                        class="text-xs text-neutral-500 hover:text-neutral-800 disabled:opacity-30 disabled:hover:text-neutral-500">▲</button>
                                    <button type="button" wire:click="moveEnumerationOptionDown({{ $index }})"
                                        @if (! isset($enumerationOptions[$index + 1]) || $enumerationOptions[$index + 1]['id'] === null) disabled @endif
                                        class="text-xs text-neutral-500 hover:text-neutral-800 disabled:opacity-30 disabled:hover:text-neutral-500">▼</button>
                                </div>
                            @endif
                            <input type="text" wire:model="enumerationOptions.{{ $index }}.name" placeholder="{{ __('選択肢名') }}"
                                class="block w-36 rounded-md border-neutral-300 text-sm shadow-sm">
                            <label class="flex items-center gap-1 text-xs text-neutral-600">
                                <input type="checkbox" wire:model="enumerationOptions.{{ $index }}.active" class="rounded border-neutral-300">
                                {{ __('有効') }}
                            </label>
                            @if ($option['id'])
                                <select wire:model="enumerationOptions.{{ $index }}.reassignTo"
                                    class="block w-48 rounded-md border-neutral-300 text-xs shadow-sm">
                                    <option value="">{{ __('削除時: 未設定にする') }}</option>
                                    @foreach ($enumerationOptions as $other)
                                        @if (($other['id'] ?? null) !== null && $other['id'] !== $option['id'])
                                            <option value="{{ $other['id'] }}">{{ __('削除時: 「:name」に置き換え', ['name' => $other['name']]) }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button type="button" wire:click="deleteEnumerationOption({{ $index }})"
                                    wire:confirm="{{ __('この選択肢を削除しますか?') }}"
                                    class="shrink-0 text-xs text-danger-bolder hover:underline">{{ __('削除') }}</button>
                            @else
                                <button type="button" wire:click="removeEnumerationOption({{ $index }})"
                                    class="shrink-0 text-xs text-neutral-500 hover:underline">{{ __('取消') }}</button>
                            @endif
                        </div>
                        @error("enumerationOptions.{$index}.name") <p class="text-sm text-danger-bolder">{{ $message }}</p> @enderror
                    @endforeach
                </div>
                <button type="button" wire:click="addEnumerationOption" class="mt-2 text-xs text-brand-bold hover:underline">
                    {{ __('+ 選択肢を追加') }}
                </button>
            </div>
        @endif

        @if ($field_format === \App\Enums\CustomFieldFormat::Progressbar->value)
            <div>
                <label for="field-ratio_interval" class="block text-sm font-medium text-neutral-700">{{ __('選択肢の刻み') }}</label>
                <select id="field-ratio_interval" wire:model="ratio_interval" class="mt-1 block w-full max-w-xs rounded-md border-neutral-300 shadow-sm sm:text-sm">
                    <option value="">{{ __('既定(:interval %)', ['interval' => \App\Support\Issues\DoneRatioSteps::interval()]) }}</option>
                    @foreach (\App\Support\Issues\DoneRatioSteps::INTERVALS as $interval)
                        <option value="{{ $interval }}">{{ $interval }} %</option>
                    @endforeach
                </select>
                @error('ratio_interval') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
            </div>
        @endif

        @if (in_array($field_format, [\App\Enums\CustomFieldFormat::String->value, \App\Enums\CustomFieldFormat::Link->value], true))
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="field-min_length" class="block text-sm font-medium text-neutral-700">{{ __('最小文字数') }}</label>
                    <input id="field-min_length" type="number" wire:model="min_length" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
                </div>
                <div>
                    <label for="field-max_length" class="block text-sm font-medium text-neutral-700">{{ __('最大文字数') }}</label>
                    <input id="field-max_length" type="number" wire:model="max_length" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
                </div>
            </div>
        @endif

        <div>
            <label for="field-regexp" class="block text-sm font-medium text-neutral-700">{{ __('正規表現による検証(任意)') }}</label>
            <input id="field-regexp" type="text" wire:model="regexp" placeholder="{{ __('例: ^[A-Z]{2}\\d{4}$') }}"
                class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
            @error('regexp') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="field-default_value" class="block text-sm font-medium text-neutral-700">{{ __('既定値(任意、新規課題作成時に自動入力)') }}</label>

            @if ($field_format === \App\Enums\CustomFieldFormat::Date->value)
                <select wire:model.live="default_value_mode" aria-label="{{ __('既定値の決め方') }}" class="mt-1 block w-full max-w-xs rounded-md border-neutral-300 shadow-sm sm:text-sm">
                    @foreach (\App\Enums\CustomFieldDefaultValueMode::cases() as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                    @endforeach
                </select>

                @if ($default_value_mode === \App\Enums\CustomFieldDefaultValueMode::DateOffset->value)
                    <input type="number" id="field-default_value" wire:model="default_value" placeholder="{{ __('例: 7(7日後)、-3(3日前)') }}"
                        class="mt-1 block w-full max-w-xs rounded-md border-neutral-300 shadow-sm sm:text-sm">
                    <p class="mt-1 text-xs text-neutral-500">{{ __('課題作成日を基準にした日数(負数で過去の日付)。') }}</p>
                @else
                    <input type="date" id="field-default_value" wire:model="default_value" class="mt-1 block w-full max-w-xs rounded-md border-neutral-300 shadow-sm sm:text-sm">
                @endif
            @else
                <input type="text" id="field-default_value" wire:model="default_value" class="mt-1 block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm">
            @endif

            @error('default_value') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
            @error('default_value_mode') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
        </div>

        <div class="flex gap-6">
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="is_required" class="rounded border-neutral-300">
                {{ __('必須項目にする') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="multiple" class="rounded border-neutral-300">
                {{ __('複数値を許可する') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="searchable" class="rounded border-neutral-300">
                {{ __('検索対象にする') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="is_filter" class="rounded border-neutral-300">
                {{ __('フィルタとして使用する') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="editable" class="rounded border-neutral-300">
                {{ __('編集可能にする(管理者は常に編集可能)') }}
            </label>
        </div>

        @if ($this->isForIssues())
        <div>
            <span class="block text-sm font-medium text-neutral-700 mb-2">{{ __('対象トラッカー') }}</span>
            <div class="flex flex-wrap gap-3">
                @foreach ($this->trackers as $tracker)
                    <label class="flex items-center gap-2 text-sm text-neutral-700">
                        <input type="checkbox" wire:model="trackerIds" value="{{ $tracker->id }}" class="rounded border-neutral-300">
                        {{ $tracker->name }}
                    </label>
                @endforeach
            </div>
            @error('trackerIds') <p class="mt-1 text-sm text-danger-bolder">{{ $message }}</p> @enderror
        </div>

        <div>
            <span class="block text-sm font-medium text-neutral-700 mb-2">{{ __('対象プロジェクト(未選択=全プロジェクト)') }}</span>
            <div class="flex flex-wrap gap-3">
                @foreach ($this->projects as $project)
                    <label class="flex items-center gap-2 text-sm text-neutral-700">
                        <input type="checkbox" wire:model="projectIds" value="{{ $project->id }}" class="rounded border-neutral-300">
                        {{ $project->name }}
                    </label>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Redmine offers visibility by role for issue, time entry, project and version fields only;
             a user or group field has no role concept, so the choice would do nothing. --}}
        @if (in_array($this->customized_type, [\App\Enums\CustomizableType::Issue->value, \App\Enums\CustomizableType::TimeEntry->value, \App\Enums\CustomizableType::Project->value, \App\Enums\CustomizableType::Version->value], true))
        <div>
            <span class="block text-sm font-medium text-neutral-700 mb-2">{{ __('閲覧可能ロール') }}</span>
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="radio" wire:model.live="visibleTo" value="all"> {{ __('すべてのロール') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="radio" wire:model.live="visibleTo" value="roles"> {{ __('選択したロールのみ(未選択=管理者のみ)') }}
            </label>
            @if ($visibleTo === 'roles')
                <div class="mt-2 flex flex-wrap gap-3" data-visible-roles>
                    @foreach ($this->roles as $role)
                        <label class="flex items-center gap-2 text-sm text-neutral-700">
                            <input type="checkbox" wire:model="roleIds" value="{{ $role->id }}" class="rounded border-neutral-300">
                            {{ $role->name }}
                        </label>
                    @endforeach
                </div>
            @endif
        </div>
        @endif

        <div class="flex gap-3">
            <button type="submit" class="btn btn-primary">
                {{ __('保存') }}
            </button>
            <a href="{{ route('custom-fields.index') }}" class="btn btn-secondary">
                {{ __('キャンセル') }}
            </a>
        </div>
    </form>
</div>
