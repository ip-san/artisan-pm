<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Message;
use App\Models\News;
use App\Models\User;
use App\Models\WikiPage;
use App\Services\WatcherService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * The watcher list of a news item, forum topic or wiki page: the viewer's
 * own watch toggle and the list a manager edits from the project's
 * members, rendered by `<x-watcher-list>`. The component names the
 * watched record in watchable() and holds its project in `$project`.
 */
trait ManagesWatchers
{
    public ?int $newWatcherId = null;

    public string $watcherSearch = '';

    abstract protected function watchable(): News|Message|WikiPage;

    /**
     * The policy ability that gates adding a watcher.
     */
    protected function addWatchersAbility(): string
    {
        return 'addWatchers';
    }

    /**
     * The policy ability that gates removing a watcher.
     */
    protected function deleteWatchersAbility(): string
    {
        return 'deleteWatchers';
    }

    /**
     * Makes the next read of the record's watchers see a change.
     */
    protected function refreshWatchers(): void
    {
        $this->watchable()->unsetRelation('watchers');
    }

    public function toggleWatch(): void
    {
        $this->authorize('watch', $this->watchable());

        app(WatcherService::class)->toggle($this->watchable(), auth()->user());

        $this->refreshWatchers();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function watcherCandidates(): Collection
    {
        return app(WatcherService::class)->candidates($this->project->users, $this->watchable()->watchers->pluck('user_id'), $this->watcherSearch);
    }

    public function pickWatcher(int $userId): void
    {
        $this->newWatcherId = $userId;
        $this->addWatcher();
    }

    public function addWatcher(): void
    {
        $this->authorize($this->addWatchersAbility(), $this->watchable());

        $data = $this->validate([
            'newWatcherId' => ['required', Rule::exists('members', 'user_id')->where('project_id', $this->project->id)],
        ]);

        app(WatcherService::class)->add($this->watchable(), (int) $data['newWatcherId']);

        $this->reset('newWatcherId');
        $this->refreshWatchers();
        unset($this->watcherCandidates);
    }

    public function removeWatcher(int $userId): void
    {
        $this->authorize($this->deleteWatchersAbility(), $this->watchable());

        app(WatcherService::class)->remove($this->watchable(), $userId);

        $this->refreshWatchers();
        unset($this->watcherCandidates);
    }
}
