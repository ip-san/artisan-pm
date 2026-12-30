<?php

declare(strict_types=1);

namespace App\CustomFields\Formats;

use App\Concerns\StoresRecordIdAsCustomFieldValue;
use App\Enums\CustomFieldFormat;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\Version;

/**
 * Redmine's "version" field format: the value is a version, chosen from those
 * the record's project can use — its own and shared ones — optionally only
 * with a status listed in `format_options.version_status`. Stored as the
 * version's id.
 */
final class VersionFormat implements ProjectScopedFormat
{
    use StoresRecordIdAsCustomFieldValue;

    public function key(): CustomFieldFormat
    {
        return CustomFieldFormat::Version;
    }

    public function label(): string
    {
        return __('バージョン');
    }

    private function recordName(int $id): ?string
    {
        return Version::query()->find($id)?->name;
    }

    public function optionsFor(CustomField $field, ?Project $project): array
    {
        $statuses = (array) ($field->format_options['version_status'] ?? []);

        $versions = $project !== null
            ? $project->sharedVersions()
            : Version::query()->with('project')->get();

        return $versions
            ->when($statuses !== [], fn ($all) => $all->filter(fn (Version $version) => in_array($version->status->value, $statuses, true)))
            ->sortBy(fn (Version $version) => mb_strtolower($version->name))
            ->mapWithKeys(fn (Version $version) => [$version->id => $project !== null && $version->project_id !== $project->id ? "{$version->project->name} - {$version->name}" : $version->name])
            ->all();
    }
}
