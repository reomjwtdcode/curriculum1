<?php

namespace App\Models\Cais\Concerns;

/**
 * The single place that keeps the filter columns (status, version, series_id,
 * program_key) equal to the matching source_record fields. It runs on every
 * Eloquent save, so the columns are always overwritten from the JSON and code
 * cannot change one without the other.
 *
 * Raw query-builder updates (Model::query()->update([...]) or DB::table(...))
 * skip model events; do not use them to change source_record or these columns.
 * Cleanup Step 3 (MD/27_Cleanup_Plan.md); the migration
 * 2026_11_16_000001_add_filter_columns_to_curriculum_records fills old rows the same way.
 */
trait SyncsRecordColumns
{
    public static function bootSyncsRecordColumns(): void
    {
        static::saving(function (self $model) {
            $model->forceFill(self::recordColumns($model->source_record ?? [], (string) $model->record_id));
        });
    }

    /** @return array{status: string, version: ?int, series_id: string, program_key: ?string} */
    public static function recordColumns(array $record, string $recordId): array
    {
        return [
            'status' => (string) ($record['approval_status'] ?? 'draft'),
            'version' => isset($record['version']) ? (int) $record['version'] : null,
            'series_id' => (string) ($record['series_id'] ?? $recordId),
            'program_key' => isset($record['program_id']) ? (string) $record['program_id'] : null,
        ];
    }
}
