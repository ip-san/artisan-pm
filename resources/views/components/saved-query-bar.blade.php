{{--
    The saved-query bar of the calendar and Gantt screens: one pill per
    saved query, the "save this query" toggle and, once toggled, the save
    form. Binds to what UsesSavedIssueQueriesForFiltering gives the
    component (showSaveForm, saveQuery(), loadQuery(), ...). The caller's
    attributes land on the bar itself; it resolves the save form's roles
    and permission only while the form is open.
--}}
@props(['savedQueries', 'canSave', 'showSaveForm', 'canManagePublicQueries', 'visibility', 'roles', 'editing'])
<div {{ $attributes->class('mb-4 flex flex-wrap items-center gap-2 text-sm') }}>
    <span class="text-neutral-500">{{ __('保存済みクエリ:') }}</span>
    @forelse ($savedQueries as $savedQuery)
        <x-saved-query-pill :query="$savedQuery" />
    @empty
        <span class="text-neutral-500">{{ __('なし') }}</span>
    @endforelse
    @if ($canSave)
        <button wire:click="$toggle('showSaveForm')" class="ml-2 text-sm text-brand-bold hover:underline">{{ __('クエリを保存') }}</button>
    @endif
</div>
@if ($showSaveForm)
    <div class="mb-4">
        <x-saved-query-save-form
            :can-manage-public-queries="$canManagePublicQueries"
            :visibility="$visibility"
            :roles="$roles"
            :editing="$editing" />
    </div>
@endif
