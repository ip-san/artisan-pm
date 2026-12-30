<?php

declare(strict_types=1);

namespace App\CustomFields\Formats;

use App\Concerns\StoresCustomFieldValueAsString;
use App\Enums\CustomFieldFormat;

final class StringFormat implements FormatContract
{
    use StoresCustomFieldValueAsString;

    public function key(): CustomFieldFormat
    {
        return CustomFieldFormat::String;
    }

    public function label(): string
    {
        return __('文字列');
    }
}
