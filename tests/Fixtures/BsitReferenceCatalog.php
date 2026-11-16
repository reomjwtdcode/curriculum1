<?php

namespace Tests\Fixtures;

use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Catalog\SavedCurricula;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class BsitReferenceCatalog extends CatalogRepository
{
    public const BASELINE = 'bsit-checklist-baseline';
    public const REVISION = 'bsit-fictional-revision';

    public function __construct(private ProgramManifest $manifest, private SavedCurricula $savedCurricula)
    {
    }

    public function load(): array
    {
        try {
            $document = $this->readDocument('bsit-program-of-study.json');
            $fiction = $this->readDocument('bsit-fictional-revision.json');
            $this->validateDocuments($document, $fiction);

            return $this->savedCurricula->addTo(
                $this->buildCatalog($document, $fiction, $this->manifest->reference()),
            );
        } catch (Throwable $exception) {
            Log::error('Curriculum catalog files could not be loaded.', [
                'operation' => 'load_catalog',
                'exception' => get_class($exception),
            ]);

            return [
                'colleges' => [],
                'departments' => [],
                'programs' => [],
                'curricula' => [],
                'subjects' => [],
                'status' => 'unavailable',
                'message' => 'The curriculum catalog could not be loaded. Try again or contact the module administrator.',
            ];
        }
    }

    private function readDocument(string $filename): array
    {
        return json_decode(File::get(database_path('imports/'.$filename)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function validateDocuments(array $document, array $fiction): void
    {
        Validator::make($document, [
            'source.filename' => ['required', 'string'],
            'subjects' => ['required', 'array', 'min:1'],
            'review_notes' => ['present', 'array'],
            'review_notes.*.page' => ['required', 'integer', 'min:1'],
            'review_notes.*.message' => ['required', 'string'],
            'semester_totals' => ['required', 'array'],
        ])->validate();
        Validator::make($fiction, [
            'changes' => ['present', 'array'],
            'changes.*' => ['array'],
            'removed' => ['present', 'array'],
            'removed.*' => ['string', 'distinct'],
            'added' => ['present', 'array'],
        ])->validate();
        $this->validateRows($document['subjects']);
        $keys = array_column($document['subjects'], 'key');
        foreach (array_merge(array_keys($fiction['changes']), $fiction['removed']) as $key) {
            if (! in_array($key, $keys, true)) {
                throw new \UnexpectedValueException('Fictional revision references an unknown checklist entry.');
            }
        }
        $this->validateRows($this->buildRevisionRows($document['subjects'], $fiction));
    }

    private function validateRows(array $rows): void
    {
        Validator::make(['rows' => $rows], [
            'rows' => ['required', 'array'],
            'rows.*.key' => ['required', 'string', 'distinct'],
            'rows.*.code' => ['required', 'string'],
            'rows.*.title' => ['required', 'string'],
            'rows.*.units' => ['required', 'numeric', 'min:0'],
            'rows.*.lecture_units' => ['present', 'nullable', 'string'],
            'rows.*.laboratory_units' => ['present', 'nullable', 'string'],
            'rows.*.prerequisites' => ['present', 'nullable', 'string'],
            'rows.*.year_level' => ['present', 'nullable', 'integer', 'min:1'],
            'rows.*.semester' => ['present', 'nullable', 'integer', 'min:1'],
            'rows.*.entry_type' => ['required', 'in:Checklist course,Elective slot,Elective option'],
            'rows.*.elective_group' => ['present', 'nullable', 'string'],
            'rows.*.position' => ['required', 'integer', 'min:1'],
            'rows.*.source_page' => ['present', 'nullable', 'integer', 'min:1'],
        ])->validate();
    }

    private function buildRevisionRows(array $rows, array $fiction): array
    {
        $revision = [];
        foreach ($rows as $row) {
            if (! in_array($row['key'], $fiction['removed'], true)) {
                $revision[] = array_replace($row, $fiction['changes'][$row['key']] ?? []);
            }
        }

        return array_merge($revision, $fiction['added']);
    }

    private function buildCatalog(array $document, array $fiction, array $reference): array
    {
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
                $rows = $this->buildRevisionRows($rows, $fiction);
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

        return [
            ...$reference,
            'curricula' => $curricula,
            'subjects' => $subjects,
            'status' => 'testing',
            'message' => 'The imported BSIT checklist is available below. Test V2 contains fictional changes for comparison; version and effective-year labels are for testing.',
        ];
    }
}
