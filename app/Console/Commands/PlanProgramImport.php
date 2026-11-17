<?php

namespace App\Console\Commands;

use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlanProgramImport extends Command
{
    protected $signature = 'curriculum:plan-program-import {--write : Save a review CSV in storage/app/imports}';

    protected $description = 'Review all supplied CLSU program entries against CAIS without changing its records';

    public function handle(ProgramManifest $manifest): int
    {
        $available = true;
        try {
            $db = DB::connection(config('curriculum.connection'));
            $existingColleges = $db->table('tbl_college')->get();
            $existingPrograms = $db->table('tbl_course')->get();
            $existingMajors = $db->table('tbl_major')->get();
        } catch (Throwable) {
            $available = false;
            $existingColleges = $existingPrograms = $existingMajors = collect();
            $this->warn('CAIS is unavailable. The plan will mark database matching as pending.');
        }
        $normalize = fn ($text) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($text ?? '')));
        $rows = [];
        foreach ($manifest->data()['colleges'] as $college) {
            $collegeIds = $existingColleges->filter(fn ($c) => in_array(
                $normalize($college['name']),
                [$normalize($c->college_name), $normalize($c->college_desc)],
                true,
            ))->pluck('college_id');
            foreach ($college['programs'] as $program) {
                $matches = $existingPrograms->filter(fn ($p) => $collegeIds->contains($p->college_id)
                    && in_array($normalize($program['name']), [$normalize($p->course_name), $normalize($p->course_desc)], true));
                $majors = $existingMajors->filter(fn ($m) => $matches->pluck('course_id')->contains($m->course_id))->pluck('major_id');
                $action = match (true) {
                    ! $available => 'database_matching_pending',
                    $collegeIds->count() !== 1 => 'college_mapping_required',
                    $matches->count() > 1 => 'ambiguous_program_match',
                    $matches->count() === 1 => 'existing_program_review',
                    default => 'program_mapping_required',
                };
                $rows[] = [
                    'college' => $college['name'], 'program_entry' => $program['name'], 'reference_key' => $program['key'],
                    'candidate_college_ids' => $collegeIds->implode('|'), 'candidate_course_ids' => $matches->pluck('course_id')->implode('|'),
                    'related_major_ids' => $majors->implode('|'), 'action' => $action,
                    'department_mapping' => 'Pending confirmation',
                    'specialization_mapping' => str_contains($program['name'], ' - ') || str_contains($program['name'], '(')
                        ? 'Review base program versus major/track'
                        : 'Review CAIS representation',
                    'required_cais_values' => 'Confirm course_name abbreviation, course_type, course_variant, course_status; preserve existing IDs',
                ];
            }
        }
        $this->info(count($rows).' program entries prepared across '.count($manifest->data()['colleges']).' colleges. No database records were changed.');
        $this->table(['Action', 'Entries'], collect($rows)->countBy('action')->map(fn ($count, $action) => [$action, $count])->values()->all());
        if ($this->option('write')) {
            $directory = storage_path('app/imports');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
            $path = $directory.'/clsu-program-import-plan.csv';
            $handle = fopen($path, 'w');
            fputcsv($handle, array_keys($rows[0]), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($handle, $row, ',', '"', '');
            }
            fclose($handle);
            $this->info('Review CSV: '.$path);
        }

        return self::SUCCESS;
    }
}
