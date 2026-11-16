<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cleanup Step 7: approval_status, version, series_id and program_id are stored only in the
 * Step 3 columns (status, version, series_id, program_key). This removes the old copies from
 * source_record. The models read them back with record()
 * (App\Models\Cais\Concerns\StoresRecordFieldsInColumns).
 *
 * Safety: every row is checked first. If any row's JSON disagrees with its columns, nothing is
 * changed and the migration stops with the list of record IDs. down() puts the fields back.
 */
return new class () extends Migration {
    private const TABLES = ['curriculum_publications', 'curriculum_proposals'];

    private const FIELDS = ['approval_status', 'version', 'series_id', 'program_id'];

    public function up(): void
    {
        $mismatches = [];
        foreach (self::TABLES as $name) {
            $this->eachRow($name, function ($row, array $record) use ($name, &$mismatches) {
                if (! $this->matchesColumns($row, $record)) {
                    $mismatches[] = $name.':'.$row->record_id;
                }
            });
        }
        if ($mismatches !== []) {
            throw new RuntimeException('These records have JSON fields that differ from their columns; nothing was changed: '
                .implode(', ', $mismatches));
        }

        DB::transaction(function () {
            foreach (self::TABLES as $name) {
                $this->eachRow($name, function ($row, array $record) use ($name) {
                    if (array_intersect_key($record, array_flip(self::FIELDS)) === []) {
                        return; // Already clean.
                    }
                    foreach (self::FIELDS as $field) {
                        unset($record[$field]);
                    }
                    DB::table($name)->where('id', $row->id)->update(['source_record' => json_encode($record)]);
                });
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (self::TABLES as $name) {
                $this->eachRow($name, function ($row, array $record) use ($name) {
                    $record['approval_status'] = $row->status;
                    $record['version'] = $row->version === null ? null : (int) $row->version;
                    $record['program_id'] = $row->program_key;
                    // A curriculum that starts its own series never stored series_id.
                    if ($row->series_id !== null && $row->series_id !== $row->record_id) {
                        $record['series_id'] = $row->series_id;
                    }
                    DB::table($name)->where('id', $row->id)->update(['source_record' => json_encode($record)]);
                });
            }
        });
    }

    /** The same rules the Step 3 migration used to fill the columns from the JSON. */
    private function matchesColumns(object $row, array $record): bool
    {
        if (array_key_exists('approval_status', $record) && (string) ($record['approval_status'] ?? 'draft') !== (string) $row->status) {
            return false;
        }
        if (array_key_exists('version', $record)
            && (isset($record['version']) ? (int) $record['version'] : null) !== ($row->version === null ? null : (int) $row->version)) {
            return false;
        }
        if (array_key_exists('series_id', $record) && (string) ($record['series_id'] ?? $row->record_id) !== (string) $row->series_id) {
            return false;
        }

        return ! array_key_exists('program_id', $record) || $record['program_id'] === $row->program_key;
    }

    private function eachRow(string $name, callable $callback): void
    {
        DB::table($name)->select('id', 'record_id', 'source_record', 'status', 'version', 'series_id', 'program_key')
            ->orderBy('id')->chunkById(200, function ($rows) use ($callback) {
                foreach ($rows as $row) {
                    $callback($row, json_decode($row->source_record, true) ?: []);
                }
            });
    }
};
