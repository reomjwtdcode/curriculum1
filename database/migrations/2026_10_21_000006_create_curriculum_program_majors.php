<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('curriculum_program_majors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_request_id')->constrained('curriculum_program_requests')->restrictOnDelete();
            $table->string('entry_key', 191)->unique();
            $table->string('name', 100);
            $table->string('name_key', 64)->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            // Cross-database CAIS mapping; validated with the parent program on approval.
            $table->integer('major_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['program_request_id', 'name_key']);
        });

        DB::table('curriculum_program_requests')->whereNotNull('major_name')->orderBy('id')
            ->each(function ($program) {
                DB::table('curriculum_program_majors')->insert([
                    'id' => (string) Str::uuid(), 'program_request_id' => $program->id,
                    // Preserve keys already retained in curricula and assignments.
                    'entry_key' => 'program-'.$program->id.'-major', 'name' => $program->major_name,
                    'name_key' => hash('sha256', mb_strtolower(trim($program->major_name))),
                    'major_id' => $program->major_id, 'position' => 0,
                    'created_at' => $program->created_at, 'updated_at' => $program->updated_at,
                ]);
            });
    }

    public function down(): void
    {
        // Rolling back cannot represent several majors in the old single field.
        // Refuse rather than silently lose newly entered majors.
        if (DB::table('curriculum_program_majors')->whereNull('deleted_at')->exists()) {
            throw new RuntimeException('Export the program majors before rolling back this migration.');
        }
        Schema::dropIfExists('curriculum_program_majors');
    }
};
