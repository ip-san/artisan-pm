<?php

declare(strict_types=1);

namespace App\Services;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Edits an existing attachment. Authorization stays with the caller.
 */
final class AttachmentService
{
    /**
     * Sets Redmine's Attachment#description from what was typed: trimmed,
     * and a blank entry clears it.
     */
    public function describe(Media $media, ?string $input): void
    {
        $this->applyDescription($media, $input);
        $media->save();
    }

    /**
     * The same rule without saving, for a caller that changes other
     * attributes of the attachment in the same write.
     */
    public function applyDescription(Media $media, ?string $input): void
    {
        $description = trim((string) $input);

        $media->setCustomProperty('description', $description !== '' ? $description : null);
    }
}
