<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('curriculum_versions', function (Blueprint $table) {
            $table->string('effective_year', 32)->nullable()->change();
        });
        Schema::table('curriculum_publications', function (Blueprint $table) {
            $table->timestamp('removed_at')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('curriculum_publications')->whereNotNull('removed_at')->exists()
            || \Illuminate\Support\Facades\DB::table('curriculum_versions')->whereNull('effective_year')->exists()) {
            throw new RuntimeException('Retain withdrawal history before rollback.');
        }
        Schema::table('curriculum_publications', fn (Blueprint $table) => $table->dropColumn('removed_at'));
        Schema::table('curriculum_versions', fn (Blueprint $table) => $table->string('effective_year', 32)->nullable(false)->change());
    }
};
