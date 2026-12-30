<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\CustomField;
use App\Models\Project;
use Illuminate\Validation\Rule;

/**
 * For a ProjectScopedFormat whose value is another record (Redmine's
 * RecordList formats): the record's id is what is stored, its name what is
 * shown, and a value is valid when it is one of the format's choices for
 * the project. The format names a record (recordName()) and lists the
 * choices (optionsFor()).
 */
trait StoresRecordIdAsCustomFieldValue
{
    /** @var array<int, string|null> */
    private array $names = [];

    /**
     * The display name of the record with this id, null when it is gone.
     */
    abstract private function recordName(int $id): ?string;

    public function storageColumn(): string
    {
        return 'value_int';
    }

    public function prepareValue(mixed $input): mixed
    {
        return $input === '' || $input === null ? null : (int) $input;
    }

    public function castValue(mixed $stored, CustomField $field): mixed
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        $id = (int) $stored;

        if (! array_key_exists($id, $this->names)) {
            $this->names[$id] = $this->recordName($id);
        }

        return $this->names[$id];
    }

    public function validationRules(CustomField $field): array
    {
        return $this->rulesFor($field, null);
    }

    public function rulesFor(CustomField $field, ?Project $project): array
    {
        return ['integer', Rule::in(array_map('intval', array_keys($this->optionsFor($field, $project))))];
    }

    public function options(CustomField $field): array
    {
        return $this->optionsFor($field, null);
    }
}
