<?php

use App\Concerns\ManagesWatchers;
use App\Models\News;
use App\Models\NewsComment;
use App\Models\Project;
use App\Services\AttachmentService;
use App\Services\NewsService;
use App\Services\ReactionService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    use ManagesWatchers;

    public Project $project;

    public News $news;

    public string $commentContent = '';

    /** @var array<int, string> attachment media id => description input value */
    public array $attachmentDescriptions = [];

    public function mount(Project $project, News $news): void
    {
        // {news} is a plain implicit binding by id, independent of the {project} route segment.
        abort_unless($news->project_id === $project->id, 404);

        $this->authorize('view', $news);

        $this->project = $project;
        $this->news = $news->load('author', 'reactions', 'watchers.user');

        foreach ($this->news->attachments() as $media) {
            $this->attachmentDescriptions[$media->id] = (string) $media->getCustomProperty('description', '');
        }
    }

    /**
     * @return Collection<int, NewsComment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return $this->news->comments()->with(['author', 'reactions', 'news.project'])->get();
    }

    public function addComment(): void
    {
        $this->authorize('comment', $this->news);

        $data = $this->validate([
            'commentContent' => ['required', 'string'],
        ]);

        app(NewsService::class)->comment($this->news, auth()->user(), $data['commentContent']);

        $this->reset('commentContent');
        unset($this->comments);
    }

    public function deleteComment(int $commentId): void
    {
        $comment = NewsComment::query()->where('news_id', $this->news->id)->findOrFail($commentId);

        $this->authorize('delete', $comment);

        $comment->delete();
        unset($this->comments);
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->news);

        app(NewsService::class)->delete($this->news);

        $this->redirect(route('news.index', $this->project), navigate: true);
    }

    /**
     * Livewire re-hydrates $this->news from the snapshot on every request
     * after the first, which drops whatever mount() eager-loaded. The
     * watcher chips read $watcher->user, so without this any follow-up
     * interaction (posting a comment, toggling a reaction) would lazy-load
     * one query per watcher.
     */
    public function rendering(): void
    {
        $this->news->loadMissing('author', 'reactions', 'watchers.user');
    }

    protected function watchable(): News
    {
        return $this->news;
    }

    protected function addWatchersAbility(): string
    {
        return 'manageWatchers';
    }

    protected function deleteWatchersAbility(): string
    {
        return 'manageWatchers';
    }

    /**
     * Reloads the watchers with their users rather than dropping the
     * relation, as rendering() reads them on every request.
     */
    protected function refreshWatchers(): void
    {
        $this->news->load('watchers.user');
    }

    public function toggleReaction(string $type, int $id): void
    {
        $reactable = match ($type) {
            'news' => News::query()->findOrFail($id),
            'news_comment' => NewsComment::query()->findOrFail($id),
            default => abort(404),
        };

        $user = auth()->user();

        if (! app(ReactionService::class)->canReact($user, $reactable)) {
            abort(403);
        }

        app(ReactionService::class)->toggle($reactable, $user);
    }

    /**
     * Matches Redmine's Attachment#description — see the same feature on
     * issues.show for the reasoning behind reading from the bound array
     * rather than taking the value as a parameter.
     */
    public function updateAttachmentDescription(int $mediaId): void
    {
        $this->authorize('update', $this->news);

        $media = $this->news->attachments()->firstWhere('id', $mediaId);
        abort_if($media === null, 404);

        app(AttachmentService::class)->describe($media, $this->attachmentDescriptions[$mediaId] ?? null);
    }
}; ?>

<div class="max-w-2xl">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <h1 class="text-xl font-semibold text-neutral-900">{{ $news->title }}</h1>
        <div class="flex flex-wrap justify-end gap-2 whitespace-nowrap">
            @can('watch', $news)
                <button wire:click="toggleWatch" class="btn btn-secondary">
                    {{ $news->isWatchedBy(auth()->user()) ? __('ウォッチ解除') : __('ウォッチ') }}
                </button>
            @endcan
            @can('update', $news)
                <a href="{{ route('news.edit', [$project, $news]) }}"
                    class="btn btn-secondary">
                    {{ __('編集') }}
                </a>
            @endcan
            @can('delete', $news)
                <button wire:click="delete" wire:confirm="{{ __('このお知らせを削除しますか?') }}"
                    class="btn btn-danger-outline">
                    {{ __('削除') }}
                </button>
            @endcan
        </div>
    </div>

    <p class="mb-4 text-xs text-neutral-500">{{ $news->author->displayName() }} — {{ \App\Support\Format\DateTimes::dateTime($news->created_at) }}</p>

    <div class="rounded-md border border-neutral-200 bg-surface p-4 mb-4">
        <p class="whitespace-pre-line text-sm text-neutral-800">{{ $news->description }}</p>
    </div>

    <div class="mb-4">
        <x-reaction-button :reactable="$news" type="news" />
    </div>

    @if ($news->watchers->isNotEmpty() || auth()->user()?->can('manageWatchers', $news))
        @php $canManageWatchers = \Illuminate\Support\Facades\Gate::check('manageWatchers', $news); @endphp
        <x-watcher-list :watchers="$news->watchers"
            :can-delete="$canManageWatchers"
            :can-add="$canManageWatchers"
            :search="$watcherSearch"
            :candidates="$canManageWatchers ? $this->watcherCandidates : collect()" />
    @endif

    @php $attachments = $news->attachments(); @endphp
    @if ($attachments->isNotEmpty())
        <h2 class="text-sm font-semibold text-neutral-900 mb-2">{{ __('添付ファイル') }}<x-attachment-bulk-links :container="$news" :count="$attachments->count()" /></h2>
        <ul class="mb-6 space-y-1">
            @foreach ($attachments as $media)
                <li class="text-sm" wire:key="news-attachment-{{ $media->id }}">
                    <div class="flex items-center gap-2">
                        <x-attachment-thumbnail :media="$media" />
                        <a href="{{ route('attachments.show', $media) }}" target="_blank" rel="noopener noreferrer" class="text-brand-bold hover:underline">
                            {{ $media->file_name }}
                        </a>
                        <span class="text-neutral-500">({{ $media->human_readable_size }})</span>
                        <x-download-count :media="$media" />
<x-attachment-preview-link :media="$media" />
                    </div>
                    @can('update', $news)
                        <div class="mt-1 flex items-center gap-2">
                            <input type="text" wire:model="attachmentDescriptions.{{ $media->id }}" placeholder="{{ __('説明(任意)') }}"
                                class="block w-full rounded-md border-neutral-300 text-xs shadow-sm">
                            <button wire:click="updateAttachmentDescription({{ $media->id }})"
                                class="shrink-0 text-xs text-brand-bold hover:underline">{{ __('保存') }}</button>
                        </div>
                    @elseif ($media->getCustomProperty('description'))
                        <p class="mt-1 text-xs text-neutral-500">{{ $media->getCustomProperty('description') }}</p>
                    @endcan
                </li>
            @endforeach
        </ul>
    @endif

    <h2 class="text-sm font-semibold text-neutral-900 mb-2">{{ __('コメント (:count)', ['count' => $this->comments->count()]) }}</h2>
    <ul class="mb-6 space-y-3">
        @foreach ($this->comments as $comment)
            <li wire:key="news-comment-{{ $comment->id }}" class="rounded-md border border-neutral-200 bg-surface p-4">
                <p class="whitespace-pre-line text-sm text-neutral-800">{{ $comment->content }}</p>
                <div class="mt-2 flex items-center justify-between text-xs text-neutral-500">
                    <span>{{ $comment->author->displayName() }} — {{ \App\Support\Format\DateTimes::dateTime($comment->created_at) }}</span>
                    <div class="flex items-center gap-2">
                        <x-reaction-button :reactable="$comment" type="news_comment" />
                        @can('delete', $comment)
                            <button wire:click="deleteComment({{ $comment->id }})" wire:confirm="{{ __('このコメントを削除しますか?') }}" class="text-danger-bolder hover:underline">{{ __('削除') }}</button>
                        @endcan
                    </div>
                </div>
            </li>
        @endforeach
    </ul>

    @can('comment', $news)
        <form wire:submit="addComment" class="space-y-2">
            <textarea wire:model="commentContent" rows="3" placeholder="{{ __('コメントを追加') }}"
                class="block w-full rounded-md border-neutral-300 shadow-sm sm:text-sm"></textarea>
            @error('commentContent') <p class="text-sm text-danger-bolder">{{ $message }}</p> @enderror
            <button type="submit" class="btn btn-primary">
                {{ __('コメントを投稿') }}
            </button>
        </form>
    @endcan
</div>
