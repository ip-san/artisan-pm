<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Issue;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Version;
use App\Support\Format\DateTimes;
use App\Support\Locale\SupportedLocales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The month grid shared by the project calendar and the cross-project
 * one: the month shown, the week layout, and the issues and versions put
 * on their days. The component decides whose issues are shown — it
 * provides calendarProjects() and the computed `engine`, and uses
 * InteractsWithQueryFilters for builtFilters().
 */
trait DrawsMonthCalendar
{
    #[Url]
    public int $year = 0;

    #[Url]
    public int $month = 0;

    /**
     * The projects whose issues and versions the calendar shows.
     *
     * @return Collection<int, Project>
     */
    abstract protected function calendarProjects(): Collection;

    /**
     * Opens on the current month unless the URL names one.
     */
    protected function defaultToCurrentMonth(): void
    {
        $this->year = $this->year ?: DateTimes::today()->year;
        $this->month = $this->month ?: DateTimes::today()->month;
    }

    /**
     * Matches Redmine's Setting.start_of_week: 0/1/6 (Sun/Mon/Sat, Carbon's
     * own day-of-week constants), defaulting to Sunday — this app has no
     * locale system to fall back to Redmine's language-based default, so
     * the prior hardcoded Sunday behavior is kept as the default here.
     */
    #[Computed]
    public function startOfWeek(): int
    {
        return Setting::get('start_of_week', Carbon::SUNDAY);
    }

    /**
     * The header row's day labels, rotated to start on the same day as
     * the grid itself.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function weekdayLabels(): array
    {
        $labels = array_map(fn (int $day): string => SupportedLocales::weekdayName($day), [7, 1, 2, 3, 4, 5, 6]);

        return [...array_slice($labels, $this->startOfWeek), ...array_slice($labels, 0, $this->startOfWeek)];
    }

    /**
     * Issues appear on their start date (▶) and their due date (◀) —
     * matching Redmine's calendar helper, which marks an issue on those
     * two days rather than spanning every day in between (the plan's
     * "month grid, not a mini-Gantt per cell" scope). An issue starting
     * and due the same day collapses to a single ◆ entry.
     *
     * @return array<int, array<int, array{date: Carbon, entries: Collection<int, array{issue: Issue|null, version: Version|null, marker: string}>, isCurrentMonth: bool}>>
     */
    #[Computed]
    public function weeks(): array
    {
        $firstOfMonth = Carbon::create($this->year, $this->month, 1);
        $gridStart = $firstOfMonth->copy()->startOfWeek($this->startOfWeek);
        $gridEnd = $firstOfMonth->copy()->endOfMonth()->endOfWeek(($this->startOfWeek + 6) % 7);

        $entriesByDate = $this->issueEntriesBetween($gridStart, $gridEnd);

        $weeks = [];
        $cursor = $gridStart->copy();

        while ($cursor->lte($gridEnd)) {
            $week = [];

            for ($i = 0; $i < 7; $i++) {
                $week[] = [
                    'date' => $cursor->copy(),
                    'entries' => $entriesByDate->get($cursor->toDateString(), collect()),
                    'isCurrentMonth' => $cursor->month === $this->month,
                ];
                $cursor->addDay();
            }

            $weeks[] = $week;
        }

        return $weeks;
    }

    /**
     * Issues on their start/due dates plus the calendar projects' versions
     * on their due date (Redmine's calendars_controller also merges
     * `@query.versions` whose effective_date falls in the grid).
     *
     * @return Collection<string, Collection<int, array{issue: Issue|null, version: Version|null, marker: string}>>
     */
    private function issueEntriesBetween(Carbon $from, Carbon $to): Collection
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $projects = $this->calendarProjects();

        $query = Issue::query()
            ->visibleToAcrossProjects(auth()->user(), $projects)
            ->where(fn ($query) => $query
                ->whereBetween('start_date', $range)
                ->orWhereBetween('due_date', $range))
            ->with(['project', 'tracker', 'status']);

        $issues = $this->engine->applyFilters($query, $this->builtFilters())->get();

        $inRange = fn (?string $date) => $date !== null && $date >= $range[0] && $date <= $range[1];
        $entries = collect();

        foreach ($issues as $issue) {
            $start = $issue->start_date?->toDateString();
            $due = $issue->due_date?->toDateString();

            if ($inRange($start)) {
                $entries->push(['date' => $start, 'issue' => $issue, 'version' => null, 'marker' => $start === $due ? 'both' : 'start']);
            }

            if ($inRange($due) && $due !== $start) {
                $entries->push(['date' => $due, 'issue' => $issue, 'version' => null, 'marker' => 'due']);
            }
        }

        $versions = Version::query()
            ->with('project')
            ->whereIn('project_id', $projects->pluck('id'))
            ->whereBetween('due_date', $range)
            ->orderBy('name')
            ->get();

        foreach ($versions as $version) {
            $entries->push(['date' => $version->due_date->toDateString(), 'issue' => null, 'version' => $version, 'marker' => 'version']);
        }

        return $entries->groupBy('date');
    }

    public function previousMonth(): void
    {
        $date = Carbon::create($this->year, $this->month, 1)->subMonthNoOverflow();
        $this->year = $date->year;
        $this->month = $date->month;
        unset($this->weeks);
    }

    public function nextMonth(): void
    {
        $date = Carbon::create($this->year, $this->month, 1)->addMonthNoOverflow();
        $this->year = $date->year;
        $this->month = $date->month;
        unset($this->weeks);
    }
}
