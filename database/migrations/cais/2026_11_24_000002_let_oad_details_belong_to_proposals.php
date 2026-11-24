<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OAD details for the Program of Study and OAD Checklist (docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md):
 * - Drops the foreign key from curriculum_oad_details.record_id to curriculum_publications. Admin enters the BOR
 *   Resolution No. while a curriculum is Waiting for CHED, when it is still a proposal. The approved version keeps
 *   the proposal's record ID, so the row stays with it. The unique index on record_id stays.
 * - Adds ched_noted_on: the date CHED noted the contents, printed on the Final Version.
 * Other databases need this migration before the code that uses it runs there.
 */
return new class () extends Migration {
    public function up(): void
    {
        if ($this->isSqlite()) {
            // SQLite cannot drop a foreign key: rebuild the table (the test database).
            $this->rebuild(foreignKey: false, chedDate: true);

            return;
        }
        Schema::table('curriculum_oad_details', function (Blueprint $table) {
            $table->dropForeign(['record_id']);
            $table->date('ched_noted_on')->nullable()->after('form_code');
        });
    }

    public function down(): void
    {
        // Rows of proposals (curricula Waiting for CHED) cannot satisfy the restored foreign key.
        DB::table('curriculum_oad_details')
            ->whereNotIn('record_id', DB::table('curriculum_publications')->select('record_id'))
            ->delete();
        if ($this->isSqlite()) {
            $this->rebuild(foreignKey: true, chedDate: false);

            return;
        }
        Schema::table('curriculum_oad_details', function (Blueprint $table) {
            $table->dropColumn('ched_noted_on');
            $table->foreign('record_id')->references('record_id')->on('curriculum_publications')->cascadeOnDelete();
        });
    }

    private function isSqlite(): bool
    {
        return Schema::getConnection()->getDriverName() === 'sqlite';
    }

    /** Recreates the table with or without the foreign key and the CHED date, keeping its rows. */
    private function rebuild(bool $foreignKey, bool $chedDate): void
    {
        Schema::rename('curriculum_oad_details', 'curriculum_oad_details_old');
        // SQLite index names are global: free the unique index name for the new table.
        Schema::table('curriculum_oad_details_old', fn (Blueprint $table) => $table->dropUnique('curriculum_oad_details_record_id_unique'));
        Schema::create('curriculum_oad_details', function (Blueprint $table) use ($foreignKey, $chedDate) {
            $table->id();
            $table->string('record_id', 80)->unique();
            $table->string('bor_resolution', 100)->nullable();
            $table->string('form_code', 191)->nullable();
            if ($chedDate) {
                $table->date('ched_noted_on')->nullable();
            }
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
            if ($foreignKey) {
                $table->foreign('record_id')->references('record_id')->on('curriculum_publications')->cascadeOnDelete();
            }
        });
        $columns = ['id', 'record_id', 'bor_resolution', 'form_code', 'updated_by', 'created_at', 'updated_at'];
        DB::table('curriculum_oad_details')->insertUsing($columns, DB::table('curriculum_oad_details_old')->select($columns));
        Schema::drop('curriculum_oad_details_old');
    }
};
