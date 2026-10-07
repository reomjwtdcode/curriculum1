<?php

namespace App\Services\Curriculum;

use Illuminate\Support\Facades\File;

class BsitTestCatalog
{
    public const BASELINE = 'bsit-checklist-baseline';
    public const REVISION = 'bsit-fictional-revision';

    public function __construct(private ProgramManifest $manifest) {}

    public function load(): array
    {
        $document = json_decode(File::get(database_path('imports/bsit-program-of-study.json')), true, 512, JSON_THROW_ON_ERROR);
        $fiction = json_decode(File::get(database_path('imports/bsit-fictional-revision.json')), true, 512, JSON_THROW_ON_ERROR);
        $reference = $this->manifest->reference();
        $curricula = $subjects = [];

        foreach ([self::BASELINE => 1, self::REVISION => 2] as $id => $version) {
            $isFiction = $version === 2;
            $curriculum = [
                'id' => $id, 'program_id' => 'bachelor-of-science-in-information-technology',
                'college_id' => 'engineering', 'program_department' => 'Department of Information Technology',
                // These labels exercise version/year filters; neither is official metadata.
                'effective_year' => '2024-2025 (test)', 'version' => $version,
                'label' => $isFiction ? 'BSIT - Fictional comparison (Test V2)' : 'BSIT - PDF checklist (Test V1)',
                'testing' => true, 'fictional' => $isFiction,
                'metadata_note' => 'Test V1/V2 are testing labels. 2024-2025 is the proposed implementation year; approved effectivity and official revision are unconfirmed.',
                'source_name' => $document['source']['filename'],
                'source_note' => $isFiction
                    ? 'Fictional revision derived from the PDF checklist. Modified values are for testing only.'
                    : 'Imported from Section 3.6, pages 12-14. Printed values retained; PDF line wrapping joined for display.',
                'review_notes' => $isFiction ? [] : $document['review_notes'],
                'printed_semester_totals' => $isFiction ? [] : $document['semester_totals'],
            ];
            $curricula[] = $curriculum;
            $rows = $document['subjects'];
            if ($isFiction) {
                $rows = array_values(array_filter($rows, fn ($row) => ! in_array($row['key'], $fiction['removed'], true)));
                foreach ($rows as &$row) {
                    $row = array_replace($row, $fiction['changes'][$row['key']] ?? []);
                }
                unset($row);
                $rows = array_merge($rows, $fiction['added']);
            }
            foreach ($rows as $row) {
                $subjects[] = [
                    ...$row,
                    'id' => $id.':'.$row['key'], 'identity' => 'bsit-checklist:'.$row['key'],
                    'curriculum_id' => $id, 'program_id' => $curriculum['program_id'],
                    'college_id' => 'engineering',
                    // The cover names the program department, not ownership of every subject.
                    'department_id' => 'unassigned',
                    'effective_year' => $curriculum['effective_year'], 'version' => $version,
                    'curriculum_label' => $curriculum['label'],
                    'provenance' => $isFiction ? 'Fictional comparison' : 'PDF checklist',
                    'prerequisite_units' => null, 'class_type' => null, 'lab_type' => null,
                ];
            }
        }

        return [...$reference, 'curricula' => $curricula, 'subjects' => $subjects,
            'status' => 'testing',
            'message' => 'BSIT testing: the PDF checklist is the baseline; Test V2 contains deliberately fictional changes. Version and effective-year labels are for testing. CAIS records are unchanged.'];
    }
}
