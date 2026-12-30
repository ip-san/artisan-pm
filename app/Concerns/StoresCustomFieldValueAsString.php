<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\CustomField;

/**
 * For a custom field format whose value is a one-line string typed
 * freely: stored as it is, and valid within the field's own length limits
 * and regular expression.
 */
trait StoresCustomFieldValueAsString
{
    public function storageColumn(): string
    {
        return 'value_string';
    }

    public function prepareValue(mixed $input): mixed
    {
        return $input === '' ? null : (string) $input;
    }

    public function castValue(mixed $stored, CustomField $field): mixed
    {
        return $stored;
    }

    public function validationRules(CustomField $field): array
    {
        $rules = ['string'];

        if ($field->max_length !== null) {
            $rules[] = "max:{$field->max_length}";
        }

        if ($field->min_length !== null) {
            $rules[] = "min:{$field->min_length}";
        }

        if ($field->regexp !== null) {
            $rules[] = "regex:{$field->regexp}";
        }

        return $rules;
    }

    public function options(CustomField $field): array
    {
        return [];
    }
}
