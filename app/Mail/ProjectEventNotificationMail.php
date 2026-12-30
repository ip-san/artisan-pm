<?php

declare(strict_types=1);

namespace App\Mail;

use App\Concerns\FormatsDatesForRecipient;
use App\Models\Message;
use App\Support\Mail\EmailDecorations;
use App\Support\Mail\MessageIdentity;
use App\Support\Mail\SenderAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Not queued itself — ProjectEventNotification is the ShouldQueue boundary,
 * like the other notification mails.
 */
final class ProjectEventNotificationMail extends Mailable
{
    use FormatsDatesForRecipient, Queueable, SerializesModels;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $headline,
        public readonly string $title,
        public readonly string $url,
        public readonly ?string $body = null,
        public readonly ?Message $threadMessage = null,
    ) {}

    /**
     * A forum post is identified by itself and references its topic, as in
     * Redmine, so a reply leads back to the topic.
     */
    public function headers(): Headers
    {
        if ($this->threadMessage === null) {
            return new Headers;
        }

        $recipientId = $this->dateRecipient?->id;
        $topic = $this->threadMessage->parent ?? $this->threadMessage;

        return new Headers(
            messageId: MessageIdentity::tokenFor($this->threadMessage, $recipientId),
            references: [MessageIdentity::tokenFor($topic, $recipientId)],
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            from: SenderAddress::configured(),
        );
    }

    public function content(): Content
    {
        return EmailDecorations::content('mail.project-event.notification', [
            'headline' => $this->headline,
            'title' => $this->title,
            'url' => $this->url,
            'body' => $this->body,
        ]);
    }
}
