<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\ImportStatus;
use App\Support\Import\CsvReader;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What the queued CSV import jobs share: the queue limits, opening the
 * import's stored file, reading a mapped cell, and marking the import
 * failed when the job itself dies. The using job keeps its import record
 * in `$this->import`.
 */
trait ImportsCsvRows
{
    public int $tries = 1;

    /**
     * A large CSV can take minutes. Kept under the database queue's
     * retry_after (660s) and the 15-minute overlap lock of the scheduler's
     * queue:work (routes/console.php), so no second worker picks the
     * import up while it is still running. Only enforced where the pcntl
     * extension is available.
     */
    public int $timeout = 600;

    /**
     * Marks the import as processing, reads its stored CSV and records the
     * row count. Null when the uploaded file is gone, the import then
     * being marked failed.
     *
     * @return array{header: list<string>, rows: list<list<string|null>>}|null
     */
    private function readImportFile(): ?array
    {
        $this->import->update(['status' => ImportStatus::Processing]);

        $disk = Storage::disk('local');

        if (! $disk->exists($this->import->file_path)) {
            $this->import->update([
                'status' => ImportStatus::Failed,
                'errors' => [['row' => 0, 'message' => __('アップロードされたファイルが見つかりません。')]],
            ]);

            return null;
        }

        $csv = CsvReader::read($disk->path($this->import->file_path));

        $this->import->update(['total_rows' => count($csv['rows'])]);

        return $csv;
    }

    /**
     * The trimmed cell of the column $field is mapped to, null when the
     * field is not mapped or the row has no such column.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, string>  $mapping
     */
    private function mapped(array $record, array $mapping, string $field): ?string
    {
        $column = $mapping[$field] ?? null;

        if ($column === null || ! array_key_exists($column, $record)) {
            return null;
        }

        $value = $record[$column];

        return $value === null ? null : trim((string) $value);
    }

    /**
     * Marks the import as completed with its outcome: how many rows were
     * imported, and the error of each row that was not.
     *
     * @param  list<array{row: int, message: string}>  $errors
     */
    private function completeImport(int $imported, array $errors): void
    {
        $this->import->update([
            'status' => ImportStatus::Completed,
            'imported_count' => $imported,
            'failed_count' => count($errors),
            'errors' => $errors,
        ]);
    }

    public function failed(Throwable $e): void
    {
        $this->import->update(['status' => ImportStatus::Failed]);
    }
}
