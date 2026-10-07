<?php

namespace App\Services\Curriculum;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class CatalogRepository
{
    public function __construct(private DemoCatalog $demo, private BsitTestCatalog $bsit) {}

    public function load(string $source): array
    {
        if ($source === 'bsit-test') {
            return $this->bsit->load();
        }
        if ($source === 'demo') {
            return $this->demo->load();
        }

        $empty = ['colleges' => [], 'departments' => [], 'programs' => [], 'curricula' => [], 'subjects' => []];
        try {
            $connection = DB::connection(config('curriculum.connection'));
            $table = config('curriculum.subject_table');
            if ($table !== 'tbl_subjects') {
                throw new InvalidArgumentException('Unsupported CAIS subject table.');
            }
            if (! $connection->getSchemaBuilder()->hasColumn($table, 'curriculum_id')) {
                return [...$empty, 'status' => 'unmapped', 'message' => 'The CAIS curriculum migration must add tbl_subjects.curriculum_id before database curricula can be displayed.'];
            }

            $colleges = $connection->table('tbl_college')->orderBy('college_id')->get()->map(fn ($r) => ['id' => (string) $r->college_id, 'name' => $r->college_desc ?: $r->college_name])->all();
            $departments = $connection->table('tbl_department')->orderBy('dept_id')->get()->map(fn ($r) => ['id' => (string) $r->dept_id, 'college_id' => (string) $r->college_id, 'name' => $r->dept_desc ?: $r->dept_name])->all();
            $programs = $connection->table('tbl_course')->orderBy('course_id')->get()->map(fn ($r) => ['id' => (string) $r->course_id, 'college_id' => (string) $r->college_id, 'name' => $r->course_desc ?: $r->course_name])->all();
            $legacyCurricula = $connection->table('tbl_curriculum')->get()->keyBy('id');
            $programIndex = collect($programs)->keyBy('id');
            $versions = collect();
            if ($connection->getSchemaBuilder()->hasTable(config('curriculum.version_table'))) {
                $versions = $connection->table(config('curriculum.version_table'))->get()->keyBy(fn ($v) => $v->curriculum_id.':'.$v->course_id);
            }
            $active = $connection->getSchemaBuilder()->hasTable(config('curriculum.effective_table'))
                ? $connection->table(config('curriculum.effective_table'))->pluck('curriculum_version_id', 'course_id')
                : collect();

            $curricula = $subjects = [];
            foreach ($connection->table($table)->orderBy('id')->get() as $row) {
                $key = ($row->curriculum_id ?? 'unassigned').':'.($row->course_id ?? 'unassigned');
                $mapping = $versions->get($key);
                $effectiveYear = $mapping?->effective_year;
                $version = $mapping ? (int) $mapping->version_number : null;
                $programId = (string) ($row->course_id ?? 'unassigned');
                $collegeId = (string) ($programIndex->get($programId)['college_id'] ?? $row->college_id ?? 'unassigned');
                $curriculumId = 'legacy:'.$key;
                $isActive = $mapping !== null && (string) $active->get($programId) === (string) $mapping->id;
                $curricula[$curriculumId] = [
                    'id' => $curriculumId, 'program_id' => $programId, 'college_id' => $collegeId,
                    'effective_year' => $effectiveYear === null ? null : (string) $effectiveYear,
                    'version' => $version,
                    'is_active' => $isActive,
                    'label' => $legacyCurricula->get($row->curriculum_id)?->code ?: 'Curriculum '.($row->curriculum_id ?? 'unassigned'),
                ];
                $subjects[] = [
                    'id' => 'legacy-subject:'.$row->id, 'curriculum_id' => $curriculumId,
                    'program_id' => $programId, 'college_id' => $collegeId,
                    'department_id' => (string) ($row->dept_id ?? 'unassigned'),
                    'effective_year' => $effectiveYear === null ? null : (string) $effectiveYear,
                    'version' => $version, 'identity' => null,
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
                'empty' => 'No curriculum subjects are available yet. The demonstration lets you review browsing and comparison while the catalog is prepared.',
                'unversioned' => 'Some subjects have no curriculum version mapping. Missing values are shown as unversioned; select All versions to review them.',
                default => null,
            };

            return compact('colleges', 'departments', 'programs', 'subjects', 'status', 'message') + ['curricula' => array_values($curricula)];
        } catch (Throwable $e) {
            // Never expose connection credentials or SQL error details in the page.
            Log::notice('CAIS curriculum catalog is unavailable.', ['exception' => get_class($e)]);

            return [...$empty, 'status' => 'unavailable', 'message' => 'The CAIS catalog is currently unavailable. You can explore the demonstration and try the database again later.'];
        }
    }
}
