<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OAD (Office of Admissions) details for the OAD Checklist PDF: the BOR Resolution No. and the
 * form code, one row per approved curriculum version. Kept out of the hashed approved snapshot.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('curriculum_oad_details', function (Blueprint $table) {
            $table->id();
            $table->string('record_id', 80)->unique();
            $table->string('bor_resolution', 100)->nullable();
            $table->string('form_code', 191)->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
            $table->foreign('record_id')->references('record_id')->on('curriculum_publications')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_oad_details');
    }
};
