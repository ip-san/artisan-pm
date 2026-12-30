<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\UserStatus;
use App\Models\Setting;
use App\Models\User;
use App\Support\Activity\ActivityEntry;
use App\Support\Activity\ActivityProvider;
use App\Support\Activity\ActivityProviderRegistry;
use App\Support\Activity\OffByDefault;
use App\Support\Format\DateTimes;
use App\Support\Preferences\UserPreferences;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The activity feed's filters, shared by the project activity page and
 * the cross-project one (Redmine's ActivitiesController#index): the
 * period, the event types and the author. The component decides whose
 * events are shown — it provides the computed `entries` — and calls
 * openActivityFeed() from mount().
 */
trait BrowsesActivity
{
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** @var array<int, string> */
    #[Url]
    public array $activeTypes = [];

    /**
     * Redmine's user_id param: narrows the feed to one author's events.
     * `@author = User.visible.active.find(...)` — an unknown, inactive, or
     * invisible id 404s (User::visible() isn't used since this app has no
     * distinct user-visibility model beyond being active; matching the
     * "unknown id 404s" behavior is what matters).
     */
    #[Url]
    public ?int $userId = null;

    /**
     * Fills in what the URL left out: the default period, and the event
     * types to show.
     */
    protected function openActivityFeed(): void
    {
        if ($this->from === '') {
            $this->from = DateTimes::today()->subDays(Setting::get('activity_days_default', 10))->toDateString();
        }

        if ($this->to === '') {
            $this->to = DateTimes::today()->toDateString();
        }

        // A resolved author 404s here (mount time) rather than lazily in
        // the entries() computed, matching Redmine finding @author before
        // building the event scope.
        $this->author;

        if ($this->activeTypes === [] && $this->userId !== null) {
            // An author filter (user_id) shows every event type — Redmine's
            // `@author.nil? ? ... : @activity.scope = :all` (:all means
            // every registered type, unlike the default scope, which
            // excludes off-by-default ones).
            $this->activeTypes = $this->providers->map->type()->values()->all();
        } elseif ($this->activeTypes === []) {
            // The types the user last applied (Redmine's activity_scope), if
            // any of them still exist; otherwise everything not off by default.
            $remembered = array_values(array_intersect((array) auth()->user()?->preference('activity_scope'), $this->providers->map->type()->all()));

            $this->activeTypes = $remembered !== []
                ? $remembered
                : $this->providers->reject(fn ($provider) => $provider instanceof OffByDefault)->map->type()->values()->all();
        }
    }

    /**
     * @return Collection<int, ActivityProvider>
     */
    #[Computed]
    public function providers(): Collection
    {
        return app(ActivityProviderRegistry::class)->all();
    }

    /**
     * Redmine's User.visible.active.find(params[:user_id]) — an unknown or
     * inactive id 404s rather than silently showing an unfiltered feed.
     */
    #[Computed]
    public function author(): ?User
    {
        if ($this->userId === null) {
            return null;
        }

        return User::query()->where('status', UserStatus::Active)->findOrFail($this->userId);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function providerLabels(): array
    {
        return $this->providers->mapWithKeys(fn ($provider) => [$provider->type() => $provider->label()])->all();
    }

    /**
     * The period as instants. The days are the viewer's: from the start
     * of the first to the end of the last in their zone.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function activityPeriod(): array
    {
        return [
            Carbon::instance(DateTimes::dayBounds($this->from)[0]),
            Carbon::instance(DateTimes::dayBounds($this->to)[1]),
        ];
    }

    /**
     * The providers of the event types being shown.
     *
     * @return Collection<int, ActivityProvider>
     */
    protected function activeProviders(): Collection
    {
        return $this->providers->filter(fn ($provider) => in_array($provider->type(), $this->activeTypes, true));
    }

    /**
     * @return Collection<string, Collection<int, ActivityEntry>>
     */
    #[Computed]
    public function groupedEntries(): Collection
    {
        return $this->entries->groupBy(fn ($entry) => DateTimes::local($entry->occurredAt)->toDateString());
    }

    /**
     * Keeps the applied event types as the user's activity_scope.
     */
    protected function rememberActivityScope(): void
    {
        if (auth()->user() !== null) {
            UserPreferences::save(auth()->user(), ['activity_scope' => $this->activeTypes]);
        }
    }
}
