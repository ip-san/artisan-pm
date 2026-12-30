<?php

declare(strict_types=1);

namespace App\CustomFields\Formats;

use App\Concerns\StoresRecordIdAsCustomFieldValue;
use App\Enums\CustomFieldFormat;
use App\Enums\UserStatus;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\User;

/**
 * Redmine's "user" field format: the value is a user, chosen from the members
 * of the record's project (optionally only those holding one of the roles in
 * `format_options.user_role`). Stored as the user's id.
 */
final class UserFormat implements ProjectScopedFormat
{
    use StoresRecordIdAsCustomFieldValue;

    public function key(): CustomFieldFormat
    {
        return CustomFieldFormat::User;
    }

    public function label(): string
    {
        return __('ユーザー');
    }

    private function recordName(int $id): ?string
    {
        return User::query()->find($id)?->displayName();
    }

    public function optionsFor(CustomField $field, ?Project $project): array
    {
        $query = User::query()->where('status', UserStatus::Active)->sortedByFormat();

        if ($project !== null) {
            $query->whereIn('id', $this->memberIds($field, $project));
        }

        return $query->get()->mapWithKeys(fn (User $user) => [$user->id => $user->displayName()])->all();
    }

    /**
     * @return array<int, int>
     */
    private function memberIds(CustomField $field, Project $project): array
    {
        $roleIds = array_map('intval', (array) ($field->format_options['user_role'] ?? []));

        if ($roleIds === []) {
            return $project->memberUserIds()->all();
        }

        $members = $project->members()->whereHas('roles', fn ($roles) => $roles->whereIn('roles.id', $roleIds))->get();
        $groupIds = $members->pluck('group_id')->filter();

        return $members->pluck('user_id')->filter()
            ->merge($groupIds->isEmpty() ? [] : User::query()->whereHas('groups', fn ($groups) => $groups->whereIn('groups.id', $groupIds))->pluck('id'))
            ->unique()->values()->all();
    }
}
