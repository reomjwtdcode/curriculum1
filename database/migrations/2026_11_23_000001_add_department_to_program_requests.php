<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('curriculum_program_requests', function (Blueprint $table) {
            // Owning department (<college>:<department>) from the local manifest; not a CAIS ID.
            $table->string('department_key', 191)->nullable();
        });

        // Existing requests belong to their author's current department, when it is in the request's college.
        $departments = DB::table('users')->whereNotNull('curriculum_department_key')
            ->pluck('curriculum_department_key', 'id');
        foreach (DB::table('curriculum_program_requests')->get(['id', 'user_id', 'college_key']) as $request) {
            $department = $departments[$request->user_id] ?? null;
            if ($department !== null && str_starts_with($department, $request->college_key.':')) {
                DB::table('curriculum_program_requests')->where('id', $request->id)->update(['department_key' => $department]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('curriculum_program_requests', function (Blueprint $table) {
            $table->dropColumn('department_key');
        });
    }
};
