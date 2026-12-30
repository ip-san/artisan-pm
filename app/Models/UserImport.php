<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\TracksImportProgress;
use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One administrator's CSV import of user accounts (Redmine's UserImport):
 * the stored file, how its columns map onto user fields, and the progress and
 * per-row errors of ImportUsersJob.
 */
#[Fillable([
    'user_id', 'original_filename', 'file_path',
    'column_mapping', 'status', 'total_rows', 'processed_rows',
    'imported_count', 'failed_count', 'errors',
])]
final class UserImport extends Model
{
    use TracksImportProgress;

    protected function casts(): array
    {
        return [
            'column_mapping' => 'array',
            'errors' => 'array',
            'status' => ImportStatus::class,
        ];
    }
}
