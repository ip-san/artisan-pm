<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What every CSV import record shares: who started it and how far the
 * job working through the file has come. Each model keeps its own casts()
 * so static analysis can read them.
 */
trait TracksImportProgress
{
    /**
     * The user who started the import.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function progressPercent(): int
    {
        if ($this->total_rows === null || $this->total_rows === 0) {
            return $this->status->isFinished() ? 100 : 0;
        }

        return (int) round(min($this->processed_rows, $this->total_rows) / $this->total_rows * 100);
    }
}
