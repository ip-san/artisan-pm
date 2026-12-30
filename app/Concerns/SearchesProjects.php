<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\AttachmentSearchMode;
use App\Models\Project;
use App\Services\SearchService;
use App\Support\Pagination\PageSize;
use App\Support\Search\SearchResult;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The search form shared by the project search and the site-wide one:
 * the query and its options, the paged results and the result type
 * labels. The component decides where to search — it provides the
 * computed `searchableProjects` and jumpToIssueIfIdQuery(), and uses
 * WithPagination.
 */
trait SearchesProjects
{
    #[Url]
    public string $query = '';

    #[Url]
    public bool $allWords = true;

    #[Url]
    public bool $titlesOnly = false;

    #[Url]
    public bool $openIssuesOnly = false;

    #[Url]
    public string $attachments = '0';

    /**
     * The projects the search runs in.
     *
     * @return Collection<int, Project>
     */
    abstract public function searchableProjects(): Collection;

    /**
     * Jumps straight to the issue when the query is an issue-id reference.
     */
    abstract private function jumpToIssueIfIdQuery(): void;

    /**
     * @return Collection<int, SearchResult>
     */
    #[Computed]
    public function results(): Collection
    {
        return app(SearchService::class)->searchAcrossProjects(
            $this->searchableProjects,
            auth()->user(),
            $this->query,
            allWords: $this->allWords,
            titlesOnly: $this->titlesOnly,
            openIssuesOnly: $this->openIssuesOnly,
            attachments: AttachmentSearchMode::tryFrom($this->attachments) ?? AttachmentSearchMode::Exclude,
        );
    }

    /**
     * One page of results() at Redmine's search_results_per_page.
     *
     * @return LengthAwarePaginator<int, SearchResult>
     */
    #[Computed]
    public function pagedResults(): LengthAwarePaginator
    {
        $perPage = PageSize::searchResults();

        return new LengthAwarePaginator(
            $this->results->forPage($this->getPage(), $perPage)->values(),
            $this->results->count(),
            $perPage,
            $this->getPage(),
            ['path' => request()->url(), 'pageName' => 'page'],
        );
    }

    /**
     * Any change to the query or a search option starts over at page 1.
     */
    public function updated(): void
    {
        $this->resetPage();
    }

    public function search(): void
    {
        $this->resetPage();
        $this->jumpToIssueIfIdQuery();

        unset($this->results);
    }

    /**
     * @return array<string, string>
     */
    public function typeLabels(): array
    {
        return [
            'issue' => __('課題'),
            'wiki-page' => 'Wiki',
            'news' => __('お知らせ'),
            'document' => __('文書'),
            'message' => __('フォーラム'),
            'changeset' => __('リポジトリ'),
            'project' => __('プロジェクト'),
        ];
    }
}
