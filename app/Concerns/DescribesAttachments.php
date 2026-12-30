<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Document;
use App\Models\Issue;
use App\Models\News;
use App\Models\WikiPage;
use App\Services\AttachmentService;

/**
 * Editing the description of a record's attachments from the page that
 * lists them (Redmine's Attachment#description). The component names the
 * record in attachmentOwner() and calls fillAttachmentDescriptions() from
 * mount().
 */
trait DescribesAttachments
{
    /** @var array<int, string> attachment media id => description input value */
    public array $attachmentDescriptions = [];

    abstract protected function attachmentOwner(): Issue|News|Document|WikiPage;

    protected function fillAttachmentDescriptions(): void
    {
        foreach ($this->attachmentOwner()->attachments() as $media) {
            $this->attachmentDescriptions[$media->id] = (string) $media->getCustomProperty('description', '');
        }
    }

    /**
     * Free text edited from wherever the attachment is listed, not just
     * at upload time. Read from the bound attachmentDescriptions array
     * (keyed by media id, pre-filled in mount()) rather than taking the
     * value as a parameter, since a wire:click can't read a sibling
     * input's live value directly.
     */
    public function updateAttachmentDescription(int $mediaId): void
    {
        $this->authorize('update', $this->attachmentOwner());

        $media = $this->attachmentOwner()->attachments()->firstWhere('id', $mediaId);
        abort_if($media === null, 404);

        app(AttachmentService::class)->describe($media, $this->attachmentDescriptions[$mediaId] ?? null);
    }
}
