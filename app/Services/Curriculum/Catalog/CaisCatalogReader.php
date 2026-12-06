<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\Curriculum;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use App\Models\Cais\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class CaisCatalogReader
{
    // Integration reader, retained for mapping verification; not a separate user mode.
    /** Reads curricula straight from the CAIS tables (prepared for the CAIS integration; not used by the catalog yet). */
    public function load(): array
    {
        $empty = ['colleges' => [], 'departments' => [], 'programs' => [], 'curricula' => [], 'subjects' => []];
        try {
            $connection = DB::connection(config('curriculum.connection'));
            $table = config('curriculum.subject_table');
            if ($table !== 'tbl_subjects') {
                throw new InvalidArgumentException('Unsupported CAIS subject table.');
            }
            if (! $connection->getSchemaBuilder()->hasColumn($table, 'curriculum_id')) {
                return [
                    ...$empty, 'status' => 'unmapped',
                    'message' => 'The CAIS curriculum migration must add tbl_subjects.curriculum_id before database curricula can be displayed.',
                ];
            }

            $colleges = $connection->table('tbl_college')->orderBy('college_id')->get()
                ->map(fn ($r) => ['id' => (string) $r->college_id, 'name' => $r->college_desc ?: $r->college_name])
                ->all();
            $departments = $connection->table('tbl_department')->orderBy('dept_id')->get()
                ->map(fn ($r) => ['id' => (string) $r->dept_id, 'college_id' => (string) $r->college_id, 'name' => $r->dept_desc ?: $r->dept_name])
                ->all();
            $programs = Program::query()->orderBy('course_id')->get()
                ->map(fn ($r) => ['id' => (string) $r->course_id, 'college_id' => (string) $r->college_id, 'name' => $r->course_desc ?: $r->course_name])
                ->all();
            $legacyCurricula = Curriculum::query()->get()->keyBy('id');
            $programIndex = collect($programs)->keyBy('id');
            $versions = collect();
            $effective = [];
            if ($connection->getSchemaBuilder()->hasTable(config('curriculum.version_table'))) {
                if (! $connection->getSchemaBuilder()->hasColumn(config('curriculum.version_table'), 'status')) {
                    return [
                        ...$empty, 'status' => 'unmapped',
                        'message' => 'Apply the CAIS version-status migration before database curricula can be displayed.',
                    ];
                }
                if (! $connection->getSchemaBuilder()->hasColumn(config('curriculum.version_table'), 'major_id')) {
                    return [
                        ...$empty, 'status' => 'unmapped',
                        'message' => 'Apply the CAIS major migration before database curricula can be displayed.',
                    ];
                }
                $versions = CurriculumVersion::query()->get()->keyBy(fn ($v) => $v->curriculum_id.':'.$v->course_id);
                // Curriculum IDs determine effectivity per program and major, not mapping IDs, years,
                // revision numbers, or the subset of curricula with subjects.
                $effective = app(EffectiveCurricula::class)->newestUsable();
            }

            $curricula = $subjects = [];
            foreach (Subject::query()->orderBy('id')->get() as $row) {
                $key = ($row->curriculum_id ?? 'unassigned').':'.($row->course_id ?? 'unassigned');
                $mapping = $versions->get($key);
                $effectiveYear = $mapping?->effective_year;
                $version = $mapping ? (int) $mapping->version_number : null;
                $programId = (string) ($row->course_id ?? 'unassigned');
                $collegeId = (string) ($programIndex->get($programId)['college_id'] ?? $row->college_id ?? 'unassigned');
                $curriculumId = 'legacy:'.$key;
                $isActive = $mapping !== null && (int) $mapping->status === 1
                    && ($effective[EffectiveCurricula::key((int) $mapping->course_id, $mapping->major_id === null ? null : (int) $mapping->major_id)] ?? null)
                        === (int) $row->curriculum_id;
                $curricula[$curriculumId] = [
                    'id' => $curriculumId, 'program_id' => $programId, 'college_id' => $collegeId,
                    'effective_year' => $effectiveYear === null ? null : (string) $effectiveYear,
                    'version' => $version,
                    'version_status' => $mapping === null ? null : (int) $mapping->status,
                    'is_active' => $isActive,
                    'label' => $legacyCurricula->get($row->curriculum_id)?->code ?: 'Curriculum '.($row->curriculum_id ?? 'unassigned'),
                ];
                $subjects[] = [
                    'id' => 'legacy-subject:'.$row->id, 'curriculum_id' => $curriculumId,
                    'program_id' => $programId, 'college_id' => $collegeId,
                    'department_id' => (string) ($row->dept_id ?? 'unassigned'),
                    'effective_year' => $effectiveYear === null ? null : (string) $effectiveYear,
                    'version' => $version, 'identity' => null,
                    'version_status' => $mapping === null ? null : (int) $mapping->status,
                    'is_active' => $isActive,
                    'code' => $row->code ?? '', 'title' => $row->description ?? '',
                    'units' => $row->units, 'year_level' => $row->year, 'semester' => $row->semester,
                    'prerequisites' => $row->pre_req_subject, 'prerequisite_units' => $row->pre_req_unit,
                    'class_type' => $row->class_type, 'lab_type' => $row->lab_type,
                ];
            }

            $hasUnmapped = collect($subjects)->contains(fn ($subject) => $subject['version'] === null);
            $status = $subjects === [] ? 'empty' : ($hasUnmapped ? 'unversioned' : 'connected');
            $message = match ($status) {
                'empty' => 'No curriculum-linked subjects are available in the local CAIS database.',
                'unversioned' => 'Some subjects have no curriculum version mapping. '
                    .'Missing values are shown as unversioned; select All versions to review them.',
                default => null,
            };

            return compact('colleges', 'departments', 'programs', 'subjects', 'status', 'message') + ['curricula' => array_values($curricula)];
        } catch (Throwable $e) {
            // Never expose connection credentials or SQL error details in the page.
            Log::notice('CAIS curriculum catalog is unavailable.', ['exception' => get_class($e)]);

            return [...$empty, 'status' => 'unavailable', 'message' => 'The CAIS catalog is currently unavailable.'];
        }
    }
}
