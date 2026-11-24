<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Widens curriculum_publications.record_hash from varchar(64) to varchar(200), recording in a migration the change
 * made by hand on the local CAIS database on November 24, 2026. Publisher still writes a 64-character SHA-256 hex
 * hash. On a copy that is already varchar(200), this changes nothing.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('curriculum_publications', function (Blueprint $table) {
            $table->string('record_hash', 200)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('curriculum_publications')->whereRaw('CHAR_LENGTH(record_hash) > 64')->exists()) {
            throw new RuntimeException('A record_hash is longer than 64 characters. Export it before rolling back.');
        }
        Schema::table('curriculum_publications', function (Blueprint $table) {
            $table->string('record_hash', 64)->change();
        });
    }
};
