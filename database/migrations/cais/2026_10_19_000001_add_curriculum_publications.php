<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('curriculum_publications', function (Blueprint $table) {
            $table->id();
            $table->string('record_id', 80)->unique();
            $table->string('record_hash', 64);
            $table->integer('curriculum_id')->unique();
            $table->bigInteger('course_id');
            // Legacy major IDs have no guaranteed unique constraint in all copies.
            // Membership is validated against tbl_major by the publishing service.
            $table->bigInteger('major_id')->nullable();
            $table->json('source_record');
            $table->json('subject_ids');
            $table->timestamps();
            $table->foreign('curriculum_id')->references('id')->on('tbl_curriculum')->restrictOnDelete();
            $table->foreign('course_id')->references('course_id')->on('tbl_course')->restrictOnDelete();
        });
        Schema::table('curriculum_versions', function (Blueprint $table) {
            // Each curriculum ID is its own series; independent uploads can both be V1.
            $table->dropUnique('cv_course_year_version_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('curriculum_publications')->exists()
            || DB::table('curriculum_versions')->select('course_id', 'effective_year', 'version_number')
                ->groupBy('course_id', 'effective_year', 'version_number')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Export and reconcile published curricula before rolling back publication storage.');
        }
        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->unique(['course_id', 'effective_year', 'version_number'], 'cv_course_year_version_unique');
        });
        Schema::dropIfExists('curriculum_publications');
    }
};
