{{--
    The month grid of the project calendar and the cross-project one: a
    cell per day holding the issues starting or due that day and the
    versions due. With showProject on, every entry names its project, as
    a day of the cross-project calendar can mix several.
--}}
@props(['weekdayLabels', 'weeks', 'showProject' => false])
<div class="overflow-x-auto rounded-md border border-neutral-200 bg-surface">
    <table class="w-full table-fixed divide-y divide-neutral-200 text-sm">
        <thead class="bg-neutral-50 text-xs uppercase text-neutral-500">
            <tr>
                @foreach ($weekdayLabels as $label)
                    <th class="px-2 py-2 text-center">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-neutral-100">
            @foreach ($weeks as $week)
                <tr wire:key="week-{{ $week[0]['date']->toDateString() }}" class="align-top">
                    @foreach ($week as $day)
                        <td wire:key="day-{{ $day['date']->toDateString() }}"
                            class="h-28 px-2 py-1 {{ $day['isCurrentMonth'] ? 'bg-surface' : 'bg-neutral-50 text-neutral-500' }}">
                            <div class="text-xs {{ $day['date']->toDateString() === \App\Support\Format\DateTimes::today()->toDateString() ? 'font-bold text-brand-bold' : 'text-neutral-500' }}">
                                {{ $day['date']->day }}
                            </div>
                            <ul class="mt-1 space-y-0.5">
                                @foreach ($day['entries'] as $entry)
                                    @if ($entry['marker'] === 'version')
                                        <li class="truncate" wire:key="cal-{{ $day['date']->toDateString() }}-version-{{ $entry['version']->id }}">
                                            <span class="text-xs text-neutral-500" title="{{ __('バージョンの期日') }}">📦</span>
                                            <a href="{{ route('versions.roadmap', $entry['version']->project) }}#roadmap-version-{{ $entry['version']->id }}"
                                                class="text-xs text-brand-bold hover:underline"
                                                title="{{ $showProject ? __(':project — バージョン: :name', ['project' => $entry['version']->project->name, 'name' => $entry['version']->name]) : __('バージョン: :name', ['name' => $entry['version']->name]) }}">
                                                @if ($showProject){{ $entry['version']->project->identifier }} @endif{{ $entry['version']->name }}
                                            </a>
                                        </li>
                                        @continue
                                    @endif
                                    @php $issue = $entry['issue']; @endphp
                                    <li class="truncate" wire:key="cal-{{ $day['date']->toDateString() }}-{{ $issue->id }}-{{ $entry['marker'] }}">
                                        @php [$markerLabel, $markerSymbol] = match ($entry['marker']) { 'start' => [__('開始日'), '▶'], 'due' => [__('期日'), '◀'], default => [__('開始日=期日'), '◆'] }; @endphp
                                        <span class="text-xs text-neutral-500" title="{{ $markerLabel }}">{{ $markerSymbol }}</span>
                                        <a href="{{ route('issues.show', [$issue->project, $issue]) }}"
                                            class="text-xs text-brand-bold hover:underline"
                                            title="@if ($showProject){{ $issue->project->name }} — @endif{{ $issue->tracker->name }} #{{ $issue->id }}: {{ $issue->subject }}">
                                            @if ($showProject){{ $issue->project->identifier }} @endif#{{ $issue->id }} {{ $issue->subject }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
