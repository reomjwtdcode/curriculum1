<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('curriculum_versions', function (Blueprint $table) {
            // Eligibility is explicit: new/unreviewed mappings are inactive.
            $table->unsignedTinyInteger('status')->default(0);
            $table->index(['course_id', 'status', 'curriculum_id'], 'cv_course_status_curriculum_index');
        });

        // Preserve existing selections as eligible before removing the old table.
        foreach (DB::table('effective_curricula')->get() as $selection) {
            DB::table('curriculum_versions')
                ->where('course_id', $selection->course_id)
                ->where('id', $selection->curriculum_version_id)
                ->update(['status' => 1]);
        }

        Schema::drop('effective_curricula');
    }

    public function down(): void
    {
        Schema::create('effective_curricula', function (Blueprint $table) {
            $table->bigInteger('course_id')->primary();
            $table->unsignedBigInteger('curriculum_version_id');
            $table->timestamps();
            $table->foreign(['course_id', 'curriculum_version_id'], 'ec_course_version_foreign')
                ->references(['course_id', 'id'])->on('curriculum_versions')->restrictOnDelete();
        });

        // The old schema can retain only the effective selection per program,
        // not eligibility of other revisions. Back up statuses before rollback.
        $latest = DB::table('curriculum_versions')->where('status', 1)
            ->select('course_id')->selectRaw('MAX(curriculum_id) as curriculum_id')
            ->groupBy('course_id');
        $selected = DB::table('curriculum_versions as versions')
            ->joinSub($latest, 'latest', function ($join) {
                $join->on('versions.course_id', '=', 'latest.course_id')
                    ->on('versions.curriculum_id', '=', 'latest.curriculum_id');
            })->select('versions.course_id', 'versions.id')->get();
        foreach ($selected as $version) {
            DB::table('effective_curricula')->insert([
                'course_id' => $version->course_id, 'curriculum_version_id' => $version->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->dropIndex('cv_course_status_curriculum_index');
            $table->dropColumn('status');
        });
    }
};
