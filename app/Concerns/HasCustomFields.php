<?php

declare(strict_types=1);

namespace App\Concerns;

use App\CustomFields\Formats\AttachmentFormat;
use App\Enums\CustomFieldFormat;
use App\Enums\CustomizableType;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Models\User;
use App\Support\Attachments\AttachmentFieldValue;
use App\Support\Authorization\AuthorizationService;
use Closure;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\HasMedia;

/**
 * Gives a model dynamic, admin-configurable custom fields backed by the
 * generic (typed) EAV table custom_field_values, keyed by this model's
 * CustomizableType discriminator. Used by Issue, Project, Version, Group,
 * and Enumeration (TimeEntryActivity) — User custom fields remain
 * future-phase scope.
 */
trait HasCustomFields
{
    /**
     * @return MorphMany<CustomFieldValue, $this>
     */
    public function customFieldValues(): MorphMany
    {
        return $this->morphMany(CustomFieldValue::class, 'customized', 'customized_type', 'customized_id');
    }

    abstract public static function customizableType(): CustomizableType;

    /**
     * The CustomField definitions that apply to this specific instance
     * (e.g. scoped by tracker/project) — implemented per consuming model
     * since what "relevant" means differs by model.
     *
     * @return Collection<int, CustomField>
     */
    abstract public function relevantCustomFields(): Collection;

    /**
     * $fields narrowed to the ones $user's role(s) in a project may see:
     * admins see them all, and so does anyone when a field has no role
     * restriction. $project is only called when the roles are needed.
     *
     * @param  Collection<int, CustomField>  $fields
     * @param  Closure(): Project  $project
     * @return Collection<int, CustomField>
     */
    protected function customFieldsVisibleTo(Collection $fields, ?User $user, Closure $project): Collection
    {
        if ($user?->is_admin) {
            return $fields->values();
        }

        $userRoles = $user ? app(AuthorizationService::class)->rolesFor($user, $project()) : collect();

        return $fields->filter(fn (CustomField $field) => $field->visibleToRoles($userRoles))->values();
    }

    public function customFieldValueFor(CustomField $field): ?CustomFieldValue
    {
        return $this->customFieldValues->firstWhere('custom_field_id', $field->id);
    }

    public function customValue(CustomField $field): mixed
    {
        return $this->customFieldValueFor($field)?->value();
    }

    /**
     * customValue() as a screen shows it (CustomFieldValue::displayValue()).
     */
    public function customDisplayValue(CustomField $field): mixed
    {
        return $this->customFieldValueFor($field)?->displayValue();
    }

    /**
     * Each relevant custom field with its value as a detail page shows it,
     * a multi-value field's values joined with commas.
     *
     * @return Collection<int, array{field: CustomField, value: mixed}>
     */
    public function customFieldDisplayValues(): Collection
    {
        return $this->relevantCustomFields()->map(fn (CustomField $field) => [
            'field' => $field,
            'value' => $field->multiple
                ? $this->customFieldValues->where('custom_field_id', $field->id)->map(fn (CustomFieldValue $value) => $value->displayValue())->join(', ')
                : $this->customDisplayValue($field),
        ]);
    }

    /**
     * This model's custom field values shaped for a Livewire form
     * property: field id => scalar, or array of scalars for a
     * multi-value field. Every custom-field-capable form's mount()
     * prefills from here.
     *
     * @param  Collection<int, CustomField>  $fields
     * @return array<int, mixed>
     */
    public function customFieldFormValues(Collection $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field->id] = $field->multiple
                ? $this->customFieldValues->where('custom_field_id', $field->id)->map(fn (CustomFieldValue $value) => $this->formValueOf($field, $value))->all()
                : ($this->customFieldValueFor($field) !== null ? $this->formValueOf($field, $this->customFieldValueFor($field)) : null);
        }

        return $values;
    }

    /**
     * What a form's input holds for a stored value. A field whose choices are
     * records (an enumeration option, a user, a version) shows the name on
     * screen but its input is bound to the id, so the id is what prefills it.
     */
    private function formValueOf(CustomField $field, CustomFieldValue $value): mixed
    {
        if (in_array($field->field_format, [CustomFieldFormat::Enumeration, CustomFieldFormat::User, CustomFieldFormat::Version, CustomFieldFormat::Attachment], true)) {
            $stored = $value->{$field->format()->storageColumn()};

            return $stored === null ? null : (string) $stored;
        }

        return $value->value();
    }

    /**
     * Saves the values of the fields in $fields (this model's
     * relevantCustomFields() for the signed-in user when not given); a
     * caller acting for someone else, such as a queued job, passes the
     * fields worked out for that user.
     *
     * @param  array<int, mixed>  $values  custom_field_id => raw input
     * @param  Collection<int, CustomField>|null  $fields
     */
    public function setCustomFieldValues(array $values, ?Collection $fields = null): void
    {
        foreach ($fields ?? $this->relevantCustomFields() as $field) {
            if (! array_key_exists($field->id, $values)) {
                continue;
            }

            $this->setCustomFieldValue($field, $values[$field->id]);
        }

        $this->unsetRelation('customFieldValues');
    }

    private function setCustomFieldValue(CustomField $field, mixed $raw): void
    {
        if ($field->multiple) {
            $this->setMultipleCustomFieldValues($field, (array) $raw);

            return;
        }

        $this->setSingleCustomFieldValue($field, $raw);
    }

    private function setSingleCustomFieldValue(CustomField $field, mixed $raw): void
    {
        if ($field->format() instanceof AttachmentFormat) {
            if ($this instanceof HasMedia) {
                AttachmentFieldValue::assign($this, $field, $raw);
            }

            return;
        }

        $value = $this->customFieldValues()->firstOrNew(['custom_field_id' => $field->id]);
        $value->{$field->format()->storageColumn()} = $field->format()->prepareValue($raw);
        $value->save();
    }

    /**
     * @param  array<int, mixed>  $items
     */
    private function setMultipleCustomFieldValues(CustomField $field, array $items): void
    {
        $this->customFieldValues()->where('custom_field_id', $field->id)->delete();

        $column = $field->format()->storageColumn();

        foreach ($items as $item) {
            $prepared = $field->format()->prepareValue($item);

            if ($prepared === null) {
                continue;
            }

            $value = $this->customFieldValues()->make();
            $value->custom_field_id = $field->id;
            $value->{$column} = $prepared;
            $value->save();
        }
    }
}
