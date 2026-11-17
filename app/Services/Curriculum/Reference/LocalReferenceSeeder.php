<?php

namespace App\Services\Curriculum\Reference;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Operator-only local bootstrap; does not assign authoritative host CAIS IDs. */
class LocalReferenceSeeder
{
    public function __construct(private readonly ProgramManifest $manifest)
    {
    }

    /** Local/testing only: fills the CAIS reference tables from the manifest (never real CAIS IDs). */
    public function run(): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw ValidationException::withMessages(['environment' => 'Reference bootstrap is local/testing only.']);
        }
        $reference = $this->manifest->reference();
        $reference['programs'] = array_values(array_filter($reference['programs'], fn ($entry) => ! isset($entry['program_request_id'])));
        $programs = collect($reference['programs'])->unique('base_program_id');
        $policy = config('curriculum_reference');
        if (! empty($policy['local_type_placeholder'])) {
            foreach ($programs as $program) {
                $policy['course_types'][$program['base_program_id']] ??= $policy['local_type_placeholder'];
            }
        }
        Validator::make($policy, ['course_status' => ['required', 'integer'], 'course_types' => ['required', 'array']])->validate();
        foreach ($programs as $program) {
            Validator::make(['type' => $policy['course_types'][$program['base_program_id']] ?? null], [
                'type' => ['required', 'string', 'max:20'],
            ], ['type.required' => 'Set course_type for '.$program['base_program_id'].' before seeding.'])->validate();
            if (mb_strlen($program['base_program_name']) > 100) {
                throw ValidationException::withMessages(['name' => 'Program name exceeds the CAIS column: '.$program['base_program_name']]);
            }
        }
        $db = DB::connection($policy['connection']);
        $mysql = $db->getDriverName() === 'mysql';
        $lock = 'curriculum-reference-'.substr(hash('sha256', $db->getDatabaseName()), 0, 24);
        if ($mysql && (int) $db->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lock])->acquired !== 1) {
            throw new \RuntimeException('Another reference seed is running.');
        }
        try {
            // MyISAM majors are not transactional. Validate policy first; reuse exact
            // scoped rows on retries. Never claim a full cross-table rollback.
            $colleges = [];
            foreach ($reference['colleges'] as $college) {
                $matches = $db->table('tbl_college')->where('college_desc', $college['name'])->get();
                $this->unique($matches->count(), $college['name']);
                $id = $matches->first()?->college_id;
                if ($id === null) {
                    $id = (int) $db->table('tbl_college')->max('college_id') + 1;
                    $db->table('tbl_college')->insert(['college_id' => $id, 'college_name' => $college['name'], 'college_desc' => $college['name']]);
                }
                $colleges[$college['id']] = (int) $id;
            }
            $courses = [];
            foreach ($programs as $program) {
                $collegeId = $colleges[$program['college_id']];
                // Display-only corrections must not create another legacy course on retry.
                $sourceName = $program['source_base_program_name'] ?? $program['base_program_name'];
                $matches = $db->table('tbl_course')->where('college_id', $collegeId)->where('course_desc', $sourceName)->get();
                $this->unique($matches->count(), $program['base_program_name']);
                $id = $matches->first()?->course_id;
                if ($id === null) {
                    $id = $db->table('tbl_course')->insertGetId([
                        'college_id' => $collegeId, 'course_name' => $sourceName,
                        'course_desc' => $sourceName,
                        'course_type' => $policy['course_types'][$program['base_program_id']],
                        'course_status' => $policy['course_status'],
                        // course_variant deliberately uses the schema default.
                    ], 'course_id');
                }
                $courses[$program['base_program_id']] = (int) $id;
            }
            $mappings = [];
            foreach ($reference['programs'] as $entry) {
                $courseId = $courses[$entry['base_program_id']];
                $majorId = null;
                if ($entry['major_name'] !== null) {
                    $matches = $db->table('tbl_major')->where('course_id', $courseId)->where('name', $entry['major_name'])->get();
                    $this->unique($matches->count(), $entry['major_name']);
                    $majorId = $matches->first()?->major_id;
                    if ($majorId === null) {
                        // Major status uses the existing database default, not a guessed convention.
                        $majorId = $db->table('tbl_major')->insertGetId(['course_id' => $courseId, 'name' => $entry['major_name']], 'major_id');
                    }
                }
                $mappings[$entry['id']] = ['course_id' => $courseId, 'major_id' => $majorId === null ? null : (int) $majorId];
            }
            $result = ['scope' => 'local-only', 'database' => $db->getDatabaseName(), 'colleges' => $colleges, 'programs' => $mappings];
            $directory = storage_path('app/imports');
            File::ensureDirectoryExists($directory);
            File::replace($directory.'/local-reference-mappings.json', json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            return $result;
        } finally {
            if ($mysql) {
                $db->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
            }
        }
    }

    private function unique(int $count, string $name): void
    {
        if ($count > 1) {
            throw ValidationException::withMessages(['reference' => 'Ambiguous existing records for '.$name.'. Resolve them before retrying.']);
        }
    }
}
