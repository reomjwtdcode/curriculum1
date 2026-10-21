<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('record_id', 80)->unique();
            $table->bigInteger('course_id');
            $table->bigInteger('major_id')->nullable();
            // One open proposal per curriculum series; closed proposals remain for audit.
            $table->string('open_series_id', 80)->nullable()->unique();
            $table->string('official_record_id', 80)->nullable();
            $table->json('source_record');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->foreign('course_id')->references('course_id')->on('tbl_course')->restrictOnDelete();
            $table->foreign('official_record_id')->references('record_id')->on('curriculum_publications')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('curriculum_proposals') && \Illuminate\Support\Facades\DB::table('curriculum_proposals')->exists()) {
            throw new RuntimeException('Export curriculum proposals before rolling back their storage.');
        }
        Schema::dropIfExists('curriculum_proposals');
    }
};
