<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The module's own login (MD/32): the forced first password change and deactivated accounts. */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // True after the Super Admin sets a temporary password: the person must choose their own first.
            $table->boolean('must_change_password')->default(false);
            // Set while the account is deactivated: the person cannot sign in.
            $table->timestamp('deactivated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['must_change_password', 'deactivated_at']));
    }
};
