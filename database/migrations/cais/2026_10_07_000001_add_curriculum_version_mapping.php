<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Legacy IDs are SIGNED integers/bigints in the supplied CAIS schema.
        Schema::create('curriculum_versions', function (Blueprint $table) {
            $table->id();
            $table->integer('curriculum_id');
            $table->bigInteger('course_id');
            $table->string('effective_year', 32);
            $table->unsignedInteger('version_number');
            $table->timestamps();
            $table->unique(['curriculum_id', 'course_id'], 'cv_curriculum_course_unique');
            $table->unique(['course_id', 'effective_year', 'version_number'], 'cv_course_year_version_unique');
            $table->unique(['course_id', 'id'], 'cv_course_id_unique');
            $table->foreign('curriculum_id')->references('id')->on('tbl_curriculum')->restrictOnDelete();
            $table->foreign('course_id')->references('course_id')->on('tbl_course')->restrictOnDelete();
        });

        Schema::create('effective_curricula', function (Blueprint $table) {
            // One explicitly selected active version per program.
            $table->bigInteger('course_id')->primary();
            $table->unsignedBigInteger('curriculum_version_id');
            $table->timestamps();
            // A program cannot select a different program's version.
            $table->foreign(['course_id', 'curriculum_version_id'], 'ec_course_version_foreign')
                ->references(['course_id', 'id'])->on('curriculum_versions')->restrictOnDelete();
        });

        Schema::table('tbl_subjects', function (Blueprint $table) {
            $table->integer('curriculum_id')->nullable()->index();
            $table->foreign('curriculum_id')->references('id')->on('tbl_curriculum')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_subjects', function (Blueprint $table) {
            $table->dropForeign(['curriculum_id']);
            $table->dropIndex(['curriculum_id']);
            $table->dropColumn('curriculum_id');
        });
        Schema::dropIfExists('effective_curricula');
        Schema::dropIfExists('curriculum_versions');
    }
};
