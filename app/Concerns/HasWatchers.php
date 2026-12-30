<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\User;
use App\Models\Watcher;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Matches Redmine's acts_as_watchable (mixed into Issue/Message/News/
 * WikiPage): a `has_many :watchers, as: :watchable` relation plus a
 * helper to check whether a given user is watching.
 */
trait HasWatchers
{
    /**
     * @return MorphMany<Watcher, $this>
     */
    public function watchers(): MorphMany
    {
        return $this->morphMany(Watcher::class, 'watchable');
    }

    public function isWatchedBy(User $user): bool
    {
        return $this->watchers->contains('user_id', $user->id);
    }
}
