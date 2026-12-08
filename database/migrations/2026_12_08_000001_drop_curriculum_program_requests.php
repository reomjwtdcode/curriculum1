<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Program requests were removed on Dec 8, 2026: a developer now adds new programs to
 * database/imports/clsu-programs.json (docs/superpowers/specs/2026-12-08-remove-program-requests-and-undecided-majors-design.md).
 * up() drops both tables with their rows. down() brings the tables back empty, with the columns, keys and indexes
 * that 2026_10_21_000005, 2026_10_21_000006, 2026_10_22_000001 and 2026_11_23_000001 gave them; the rows are not
 * restored.
 */
return new class () extends Migration {
    public function up(): void
    {
        // The majors table points at the requests table, so it goes first.
        Schema::dropIfExists('curriculum_program_majors');
        Schema::dropIfExists('curriculum_program_requests');
    }

    public function down(): void
    {
        Schema::create('curriculum_program_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('college_key', 100);
            $table->string('name', 100);
            $table->string('major_name', 100)->nullable();
            $table->string('identity_hash', 64)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('edit_count')->default(1);
            $table->unsignedInteger('returned_edit_count')->nullable();
            $table->text('remarks')->nullable();
            $table->json('history');
            $table->integer('course_id')->nullable();
            $table->integer('major_id')->nullable();
            $table->string('mapping_database')->nullable();
            $table->timestamps();
            $table->string('checklist_structure', 30)->default('separate');
            $table->string('department_key', 191)->nullable();
        });
        Schema::create('curriculum_program_majors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_request_id')->constrained('curriculum_program_requests')->restrictOnDelete();
            $table->string('entry_key', 191)->unique();
            $table->string('name', 100);
            $table->string('name_key', 64)->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            $table->integer('major_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['program_request_id', 'name_key']);
        });
    }
};
