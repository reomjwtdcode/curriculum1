<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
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
            // CAIS and module authentication can use separate connections; mappings
            // are validated against the named database before approval and use.
            $table->integer('course_id')->nullable();
            $table->integer('major_id')->nullable();
            $table->string('mapping_database')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_program_requests');
    }
};
