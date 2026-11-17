<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Department Chair's comments on a semester (year level + semester) of a returned curriculum, for the Contents
 * Noted checklist sent to CHED. One row per record and semester. Kept out of the hashed source_record, and printed
 * on neither the Program of Study nor the OAD Checklist. See MD/30_Semester_Comments.md.
 * No foreign key: the record can be a proposal or a publication.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('curriculum_semester_comments', function (Blueprint $table) {
            $table->id();
            $table->string('record_id', 80);
            $table->unsignedSmallInteger('year_level');
            $table->unsignedTinyInteger('semester');
            $table->text('comment');
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
            $table->unique(['record_id', 'year_level', 'semester'], 'curriculum_semester_comments_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_semester_comments');
    }
};
