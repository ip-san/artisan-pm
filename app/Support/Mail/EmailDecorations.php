<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Models\Setting;
use App\Support\Markdown\WikiMarkdownRenderer;
use Illuminate\Mail\Mailables\Content;

/**
 * The `emails_header` / `emails_footer` settings as the HTML part of a
 * notification shows them: formatted as Markdown, as Redmine's mailer
 * layout does with Setting.text_formatting. The text part keeps the raw text.
 */
final class EmailDecorations
{
    public static function headerHtml(): string
    {
        return self::html((string) Setting::get('emails_header', ''));
    }

    public static function footerHtml(): string
    {
        return self::html((string) Setting::get('emails_footer', ''));
    }

    /**
     * A notification's body: the view named $view and its "-text" twin,
     * given $data and the header and footer. With Redmine's
     * Setting.plain_text_mail on, the message is text/plain only (no
     * multipart HTML part), which a Content without a view renders.
     *
     * @param  array<string, mixed>  $data
     */
    public static function content(string $view, array $data): Content
    {
        $data += [
            'header' => Setting::get('emails_header', ''),
            'footer' => Setting::get('emails_footer', ''),
            'headerHtml' => self::headerHtml(),
            'footerHtml' => self::footerHtml(),
        ];

        if ((bool) Setting::get('plain_text_mail', false)) {
            return new Content(text: "{$view}-text", with: $data);
        }

        return new Content(view: $view, text: "{$view}-text", with: $data);
    }

    private static function html(string $text): string
    {
        return trim($text) === '' ? '' : app(WikiMarkdownRenderer::class)->render($text);
    }
}
