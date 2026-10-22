<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('curriculum_program_requests', function (Blueprint $table) {
            $table->string('checklist_structure', 30)->default('separate');
        });
    }

    public function down(): void
    {
        Schema::table('curriculum_program_requests', function (Blueprint $table) {
            $table->dropColumn('checklist_structure');
        });
    }
};
