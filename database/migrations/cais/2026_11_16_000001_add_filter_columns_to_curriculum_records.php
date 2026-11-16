<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cleanup Step 3: copy status, version, series and program out of source_record
 * into real columns so the database can filter on them. source_record keeps the
 * same fields for now; the models keep both in step on every save
 * (App\Models\Cais\Concerns\SyncsRecordColumns).
 */
return new class () extends Migration {
    private const TABLES = ['curriculum_publications', 'curriculum_proposals'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->string('status', 20)->default('draft');
                $table->unsignedInteger('version')->nullable();
                $table->string('series_id', 80)->nullable();
                $table->string('program_key', 191)->nullable();
                $table->index('status', $name.'_status_index');
                $table->index(['course_id', 'series_id'], $name.'_course_series_index');
                $table->index('program_key', $name.'_program_key_index');
            });
            $this->fill($name);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex($name.'_status_index');
                $table->dropIndex($name.'_course_series_index');
                $table->dropIndex($name.'_program_key_index');
                $table->dropColumn(['status', 'version', 'series_id', 'program_key']);
            });
        }
    }

    /** Fill the new columns from each row's existing source_record JSON, in batches. */
    private function fill(string $name): void
    {
        DB::table($name)->select('id', 'record_id', 'source_record')->orderBy('id')
            ->chunkById(200, function ($rows) use ($name) {
                foreach ($rows as $row) {
                    $record = json_decode($row->source_record, true) ?: [];
                    DB::table($name)->where('id', $row->id)->update([
                        'status' => (string) ($record['approval_status'] ?? 'draft'),
                        'version' => isset($record['version']) ? (int) $record['version'] : null,
                        'series_id' => $record['series_id'] ?? $row->record_id,
                        'program_key' => $record['program_id'] ?? null,
                    ]);
                }
            });
    }
};
