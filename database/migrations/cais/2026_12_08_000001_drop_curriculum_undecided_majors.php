<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Students without a major" was removed on Dec 8, 2026: CAIS picks each student's curriculum itself, from the year in
 * the student's ID number (docs/superpowers/specs/2026-12-08-remove-program-requests-and-undecided-majors-design.md).
 * up() drops curriculum_undecided_majors with its rows. down() brings the table back empty, as 2026_12_06_000001
 * created it; the rows are not restored. curriculum_versions.major_id stays: CAIS still needs each curriculum's major.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('curriculum_undecided_majors');
    }

    public function down(): void
    {
        Schema::create('curriculum_undecided_majors', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('course_id')->unique();
            $table->bigInteger('major_id');
            $table->string('set_by', 64)->nullable();
            $table->timestamps();
        });
    }
};
