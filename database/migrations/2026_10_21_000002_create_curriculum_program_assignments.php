<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_program_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Exact manifest entry, including its major. This is not a guessed CAIS ID.
            $table->string('program_key', 191);
            $table->timestamps();
            $table->unique(['user_id', 'program_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_program_assignments');
    }
};
