<?php

declare(strict_types=1);

namespace App\Support\Query;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sorts a list by the record a foreign key points at rather than by the
 * key itself, as Redmine's QueryColumn :sortable statements do: lookups by
 * their position (trackers, statuses, enumerations), projects and
 * categories by name, versions by Version.fields_for_order_statement and
 * users by User.fields_for_order_statement. A record with no such row
 * sorts as NULL, where Redmine's LEFT OUTER JOIN puts it.
 */
final class AssociationSort
{
    /**
     * @return Closure(Builder<*>, string): Builder<*>
     */
    public static function byPosition(string $table, string $foreignKey): Closure
    {
        return self::by($table, $foreignKey, ["{$table}.position"]);
    }

    /**
     * @return Closure(Builder<*>, string): Builder<*>
     */
    public static function byName(string $table, string $foreignKey): Closure
    {
        return self::by($table, $foreignKey, ["{$table}.name"]);
    }

    /**
     * Versions with a date first, by date, then by name.
     *
     * @return Closure(Builder<*>, string): Builder<*>
     */
    public static function version(string $foreignKey): Closure
    {
        return self::by('versions', $foreignKey, ['CASE WHEN versions.due_date IS NULL THEN 1 ELSE 0 END', 'versions.due_date', 'versions.name', 'versions.id']);
    }

    /**
     * Users in the order of the user_format setting.
     *
     * @return Closure(Builder<*>, string): Builder<*>
     */
    public static function user(string $foreignKey): Closure
    {
        return self::by('users', $foreignKey, User::orderExpressionsForFormat());
    }

    /**
     * @param  list<string>  $expressions  over $table
     * @return Closure(Builder<*>, string): Builder<*>
     */
    private static function by(string $table, string $foreignKey, array $expressions): Closure
    {
        return function (Builder $query, string $direction) use ($table, $foreignKey, $expressions): Builder {
            $key = $query->qualifyColumn($foreignKey);

            foreach ($expressions as $expression) {
                $query->orderByRaw("(SELECT {$expression} FROM {$table} WHERE {$table}.id = {$key}) {$direction}");
            }

            return $query;
        };
    }
}
