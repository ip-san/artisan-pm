<?php

declare(strict_types=1);

namespace App\Support\Wiki;

use App\Models\Project;
use App\Models\WikiPage;
use App\Support\Markdown\WikiMarkdownRenderer;

/**
 * A wiki page's current version rendered as a minimal standalone HTML
 * document — what Redmine's format=html export of one page sends, and what
 * the wiki-wide ZIP export holds for each page.
 */
final class WikiHtmlExport
{
    public static function document(WikiPage $page, Project $project): string
    {
        $title = e($page->title);
        $body = app(WikiMarkdownRenderer::class)->render($page->currentVersion->text ?? '', $project, $page->attachments(), $page);

        return <<<HTML
            <!DOCTYPE html>
            <html lang="ja">
            <head>
            <meta charset="UTF-8">
            <title>{$title}</title>
            </head>
            <body>
            <h1>{$title}</h1>
            {$body}
            </body>
            </html>
            HTML;
    }
}
