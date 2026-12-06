<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Curriculum per major (docs/superpowers/specs/2026-12-06-curriculum-per-major-design.md):
 * - Adds curriculum_versions.major_id, so CAIS can pick the newest usable curriculum per program and major.
 *   Existing rows take the major saved with their publication; rows without a publication stay empty
 *   ("saved without a major"), which is how they behave today.
 * - Creates curriculum_undecided_majors: per program, the major whose curriculum students without a major follow.
 * No foreign keys to tbl_major: it is MyISAM, and legacy major IDs are not guaranteed unique.
 * Other databases need this migration before the code that uses it runs there.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->bigInteger('major_id')->nullable();
            $table->index(['course_id', 'major_id', 'status', 'curriculum_id'], 'cv_course_major_status_curriculum_index');
        });
        Schema::create('curriculum_undecided_majors', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('course_id')->unique();
            $table->bigInteger('major_id');
            // The Super Admin's user ID, as a string like the change log's actor_id.
            $table->string('set_by', 64)->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('curriculum_publications')) {
            $publications = DB::table('curriculum_publications')->whereNotNull('curriculum_id')->whereNotNull('major_id')
                ->get(['curriculum_id', 'major_id']);
            foreach ($publications as $publication) {
                DB::table('curriculum_versions')->where('curriculum_id', $publication->curriculum_id)
                    ->update(['major_id' => $publication->major_id]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_undecided_majors');
        // SQLite needs the index and the column dropped in separate statements.
        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->dropIndex('cv_course_major_status_curriculum_index');
        });
        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->dropColumn('major_id');
        });
    }
};
