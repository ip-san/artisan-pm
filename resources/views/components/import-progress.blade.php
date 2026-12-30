{{--
    The progress card of a CSV import's status page: the file name, a
    progress bar, the outcome and the per-row errors, polling the
    component's refresh() until the import is finished. The slot (the
    link back to the list) shows once it is.
--}}
@props(['import'])
<div @if (! $import->status->isFinished()) wire:poll.5s="refresh" @endif class="rounded-md border border-neutral-200 bg-surface p-4">
    <p class="text-sm text-neutral-700 mb-2">{{ $import->original_filename }}</p>

    <div class="mb-2 h-2 w-full overflow-hidden rounded-full bg-neutral-200">
        <div class="h-2 rounded-full bg-brand-bold" style="width: {{ $import->progressPercent() }}%"></div>
    </div>

    <p class="text-sm text-neutral-600">
        @if ($import->status === \App\Enums\ImportStatus::Pending)
            {{ __('実行を待機しています…') }}
        @elseif ($import->status === \App\Enums\ImportStatus::Processing)
            {{ __('処理中: :processed / :total 件', ['processed' => $import->processed_rows, 'total' => $import->total_rows ?? '?']) }}
        @elseif ($import->status === \App\Enums\ImportStatus::Completed)
            {{ __('完了しました。成功 :imported 件 / 失敗 :failed 件', ['imported' => $import->imported_count, 'failed' => $import->failed_count]) }}
        @elseif ($import->status === \App\Enums\ImportStatus::Failed)
            {{ __('インポートに失敗しました。') }}
        @endif
    </p>

    @if ($import->status->isFinished() && ! empty($import->errors))
        <div class="mt-4">
            <h2 class="text-sm font-semibold text-neutral-900 mb-2">{{ __('エラー一覧') }}</h2>
            <ul class="max-h-64 space-y-1 overflow-y-auto text-xs text-danger-bolder">
                @foreach ($import->errors as $error)
                    <li>{{ __(':row行目: :message', ['row' => $error['row'], 'message' => $error['message']]) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($import->status->isFinished())
        {{ $slot }}
    @endif
</div>
