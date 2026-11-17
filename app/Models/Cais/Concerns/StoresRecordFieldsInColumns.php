<?php

namespace App\Models\Cais\Concerns;

use App\Services\Curriculum\Approval\ApprovalStatus;

/**
 * Four record fields are stored only in real columns, never in the source_record JSON
 * (cleanup Step 7, MD/27_Cleanup_Plan.md):
 *
 *   approval_status -> status, version -> version, series_id -> series_id, program_id -> program_key
 *
 * - Read a record with record(), not ->source_record: it adds the four fields back from the columns,
 *   so callers get the same array shape as before.
 * - Write as before: put the fields in the array and assign it to source_record. On save, any of the
 *   four fields present in the array moves into its column and is removed from the JSON. A field that
 *   is missing from the array leaves its column unchanged, so a save that does not mention the status
 *   never resets it.
 * - status can never be null: saving with a null status throws instead of saving.
 *
 * Raw query-builder updates (Model::query()->update([...]) or DB::table(...)) skip model events;
 * do not use them to change source_record.
 */
trait StoresRecordFieldsInColumns
{
    /** Laravel runs this when the model boots: before every save, the column fields move out of the JSON. */
    public static function bootStoresRecordFieldsInColumns(): void
    {
        static::saving(function (self $model) {
            $model->moveRecordFieldsToColumns();
        });
    }

    /** The values the last record() result was built from, and that result (see record()). */
    private ?array $recordSource = null;

    private array $recordResult = [];

    /**
     * The saved record, with the four column-stored fields added back.
     * Decoding the JSON is the slow part (about 0.5 ms for a full curriculum), so the result is remembered and
     * rebuilt only when the raw JSON or one of the column fields changes.
     */
    public function record(): array
    {
        $attributes = $this->getAttributes();
        $source = [
            $attributes['source_record'] ?? null, $this->status, $this->version,
            $this->program_key, $this->series_id, $this->record_id,
        ];
        if ($this->recordSource !== $source) {
            $this->recordResult = $this->buildRecord();
            $this->recordSource = $source;
        }

        return $this->recordResult;
    }

    private function buildRecord(): array
    {
        $record = $this->source_record ?? [];
        // Rows not yet cleaned by the Step 7 migration may still carry old copies; the columns win.
        unset($record['approval_status'], $record['version'], $record['series_id'], $record['program_id']);
        $record['approval_status'] = $this->status;
        $record['version'] = $this->version;
        if ($this->program_key !== null) {
            $record['program_id'] = $this->program_key;
        }
        // A curriculum that starts its own series never stored series_id; keep that shape
        // (Publisher rejects a version 1 record that claims a series_id).
        if ($this->series_id !== null && $this->series_id !== $this->record_id) {
            $record['series_id'] = $this->series_id;
        }

        return $record;
    }

    private function moveRecordFieldsToColumns(): void
    {
        $record = $this->source_record ?? [];
        if (array_key_exists('approval_status', $record)) {
            if ($record['approval_status'] === null) {
                throw new \LogicException('Curriculum record '.$this->record_id.' cannot be saved with a null status.');
            }
            $this->status = (string) $record['approval_status'];
        }
        if (array_key_exists('version', $record)) {
            $this->version = $record['version'] === null ? null : (int) $record['version'];
        }
        if (array_key_exists('series_id', $record)) {
            $this->series_id = (string) ($record['series_id'] ?? $this->record_id);
        }
        if (array_key_exists('program_id', $record)) {
            $this->program_key = $record['program_id'] === null ? null : (string) $record['program_id'];
        }
        unset($record['approval_status'], $record['version'], $record['series_id'], $record['program_id']);
        $this->source_record = $record;

        if (! $this->exists) {
            // New rows: the same defaults the Step 3 columns always used.
            if (! array_key_exists('status', $this->getAttributes())) {
                $this->status = ApprovalStatus::DRAFT;
            }
            $this->series_id ??= (string) $this->record_id;
        }
        if ($this->status === null) {
            throw new \LogicException('Curriculum record '.$this->record_id.' cannot be saved with a null status.');
        }
    }
}
