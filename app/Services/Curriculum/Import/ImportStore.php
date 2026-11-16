<?php

namespace App\Services\Curriculum\Import;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\Remarks;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\Draft\ProposalStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\ChecklistPrerequisites;
use App\Services\Curriculum\Validation\ChecklistUnits;
use App\Services\Curriculum\Validation\CourseIdentity;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\Filename;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImportStore
{
    public const FIELDS = [
        'code', 'title', 'lecture_units', 'laboratory_units', 'units', 'prerequisites',
        'year_level', 'semester', 'entry_type', 'elective_group', 'specialization', 'source_page',
    ];

    private const PREREQUISITE_FIELDS = ['row_key', 'prerequisite_subjects', 'prerequisite_text'];

    public function metadataRules(): array
    {
        $programs = app(ProgramManifest::class)->reference()['programs'];

        return [
            'program' => ['required', 'string', Rule::in(array_column($programs, 'id'))],
            'title' => ['required', 'string', 'max:180'],
            'effectiveYear' => ['nullable', 'string', 'max:40'],
            'startPage' => ['nullable', 'required_with:endPage', 'integer', 'min:1', 'max:150'],
            'endPage' => ['nullable', 'required_with:startPage', 'integer', 'gte:startPage', 'max:150'],
        ];
    }

    public function preview(UploadedFile $pdf, array $metadata, string $owner): array
    {
        $metadata = Validator::make($metadata, $this->metadataRules())->validate();
        Validator::make(['pdf' => $pdf], [
            'pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('curriculum_imports.max_kilobytes')],
        ])->validate();
        if (strtolower($pdf->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['pdf' => 'Choose a file with the .pdf extension.']);
        }
        $program = collect(app(ProgramManifest::class)->reference()['programs'])->firstWhere('id', $metadata['program']);
        app(Filename::class)->validate($pdf->getClientOriginalName(), $program);
        $hash = hash_file('sha256', $pdf->getRealPath());
        foreach (app(Snapshots::class)->all() as $active) {
            $record = $active->source_record;
            if (($record['program_id'] ?? null) === $metadata['program'] && ($record['source']['sha256'] ?? null) === $hash) {
                throw ValidationException::withMessages(['pdf' => 'This PDF has an existing curriculum version for this program. Open it or remove its remaining versions before reimporting.']);
            }
        }
        $id = 'import-'.hash('sha256', $metadata['program'].'|'.$hash);
        // Retain each withdrawn generation; a replacement gets a distinct stable ID.
        // Concurrent previews resolve to the same replacement, keeping save locking effective.
        while (true) {
            $publication = CurriculumPublication::query()->where('record_id', $id)->first();
            $proposal = $publication ? null : CurriculumProposal::query()->where('record_id', $id)->first();
            // Old backup JSON files (from before Nov 16, 2026) are not catalog entries,
            // but they keep their IDs reserved so a new upload never reuses one.
            $backupExists = Storage::disk('local')->exists('curriculum-imports/records/'.$id.'.json');
            if (! $publication && ! $proposal && ! $backupExists) {
                break;
            }
            $removed = match (true) {
                $publication !== null => $publication->removed_at !== null,
                $proposal !== null => $proposal->removed_at !== null,
                default => true,
            };
            if (! $removed) {
                throw ValidationException::withMessages(['pdf' => 'This PDF has already been imported for this program. Open its existing curriculum instead.']);
            }
            $id = 'import-'.hash('sha256', $id.'|replacement');
        }
        $result = app(ProgramOfStudyExtractor::class)->extract(
            $pdf->getRealPath(),
            empty($metadata['startPage']) ? null : (int) $metadata['startPage'],
            empty($metadata['endPage']) ? null : (int) $metadata['endPage'],
        );
        $token = (string) Str::uuid();
        $path = $pdf->storeAs('curriculum-imports/drafts', $token.'.pdf', 'local');
        if (! $path) {
            throw new \RuntimeException('Unable to store curriculum source.');
        }
        $draft = [
            'id' => $id, 'token' => $token, 'owner' => $owner, 'path' => $path,
            'sha256' => $hash, 'filename' => mb_substr($pdf->getClientOriginalName(), 0, 255),
            'metadata' => $metadata, 'extraction' => $result,
        ];
        if (! Cache::put('curriculum-import:'.$token, $draft, now()->addHours(2))) {
            Storage::disk('local')->delete($path);
            throw new \RuntimeException('Unable to store curriculum preview.');
        }

        return ['token' => $token, ...$result,
            'subjects' => app(CourseIdentity::class)->editorRows($id, $result['subjects']),
        ];
    }

    public function draft(string $token, string $owner): array
    {
        $draft = Cache::get('curriculum-import:'.$token);
        if (! is_array($draft) || ! hash_equals($draft['owner'], $owner)) {
            throw ValidationException::withMessages(['pdf' => 'The preview expired or belongs to another session. Extract the PDF again.']);
        }

        return $draft;
    }

    public function validateRows(mixed $rows, ?array $pages = null, bool $revision = false): array
    {
        $rules = [
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*' => ['required', 'array:'.implode(',', [...self::FIELDS, ...self::PREREQUISITE_FIELDS])],
            'rows.*.code' => ['required', 'string', 'max:100'],
            'rows.*.title' => ['required', 'string', 'max:1000'],
            'rows.*.units' => ['required', 'numeric', 'min:0', 'max:100'],
            'rows.*.lecture_units' => ['present', 'nullable', function ($attribute, $value, $fail) {
                if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 40) {
                    $fail('Enter units as a whole number from 0 to 12.');
                }
            }],
            'rows.*.laboratory_units' => ['present', 'nullable', function ($attribute, $value, $fail) {
                if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 40) {
                    $fail('Enter units as a whole number from 0 to 12.');
                }
            }],
            'rows.*.prerequisites' => ['present', 'nullable', 'string', 'max:2000'],
            'rows.*.row_key' => ['sometimes', 'required', 'uuid', 'distinct:strict'],
            'rows.*.prerequisite_subjects' => ['sometimes', 'array', 'max:500'],
            'rows.*.prerequisite_subjects.*' => ['required', 'string', 'uuid'],
            'rows.*.prerequisite_text' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rows.*.year_level' => ['present', 'nullable', 'integer', 'between:1,6'],
            'rows.*.semester' => ['present', 'nullable', 'integer', 'between:1,3'],
            'rows.*.entry_type' => ['required', Rule::in(['Checklist course', 'Elective slot', 'Elective option'])],
            'rows.*.specialization' => ['nullable', 'string', 'max:100'],
            'rows.*.elective_group' => ['present', 'nullable', 'string', 'max:255'],
            'rows.*.source_page' => $pages === null
                ? ['present', 'nullable', 'integer', 'prohibited']
                : [$revision ? 'nullable' : 'required', 'integer', Rule::in($pages)],
        ];
        $validated = Validator::make(['rows' => $rows], $rules)->validate()['rows'];
        $errors = [];
        foreach ($validated as $index => $row) {
            if (filled($row['specialization'] ?? null) && $row['entry_type'] !== 'Elective option') {
                $errors['rows.'.$index.'.specialization'] = 'Assign a specialization to an elective choice. Common checklist courses and elective slots are counted once.';
            }
            if ($row['entry_type'] === 'Elective option') {
                if (blank($row['elective_group'])) {
                    $errors['rows.'.$index.'.elective_group'] = 'Enter the elective option group from the Program of Study.';
                }
            } else {
                foreach (['year_level', 'semester'] as $field) {
                    if (blank($row[$field])) {
                        $errors['rows.'.$index.'.'.$field] = 'Enter the checklist year and semester.';
                    }
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (! collect($validated)->contains(fn ($row) => $row['entry_type'] !== 'Elective option')) {
            throw ValidationException::withMessages(['rows' => 'Include the Program of Study checklist, not only elective options.']);
        }

        return app(ChecklistPrerequisites::class)->resolve(array_values($validated));
    }

    public function validateUnfinishedRows(array $rows): array
    {
        return Validator::make(['rows' => $rows], [
            'rows' => ['present', 'array', 'max:500'],
            'rows.*' => ['array:'.implode(',', [...self::FIELDS, ...self::PREREQUISITE_FIELDS])],
            'rows.*.code' => ['nullable', 'string', 'max:100'],
            'rows.*.title' => ['nullable', 'string', 'max:1000'],
            'rows.*.lecture_units' => ['present'], 'rows.*.laboratory_units' => ['present'], 'rows.*.units' => ['present'],
            'rows.*.prerequisites' => ['nullable', 'string', 'max:2000'],
            'rows.*.prerequisite_text' => ['nullable', 'string', 'max:2000'],
            'rows.*.row_key' => ['nullable', 'uuid'],
            'rows.*.prerequisite_subjects' => ['nullable', 'array', 'max:500'],
            'rows.*.prerequisite_subjects.*' => ['string', 'uuid'],
            'rows.*.year_level' => ['nullable', 'integer', 'between:1,6'],
            'rows.*.semester' => ['nullable', 'integer', 'between:1,3'],
            'rows.*.entry_type' => ['nullable', Rule::in(['Checklist course', 'Elective slot', 'Elective option'])],
            'rows.*.specialization' => ['nullable', 'string', 'max:100'],
            'rows.*.elective_group' => ['nullable', 'string', 'max:180'],
            'rows.*.source_page' => ['nullable', 'integer', 'between:1,150'],
        ])->validate()['rows'];
    }

    public function manualMetadataRules(): array
    {
        return [
            ...array_intersect_key($this->metadataRules(), array_flip(['program', 'title', 'effectiveYear'])),
            'sourceReference' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function calculateManualUnits(array $rows): array
    {
        return app(ChecklistUnits::class)->validate($rows, calculate: true);
    }

    /** Saves a manual curriculum as a database proposal. Retrying the same form returns the same ID. */
    public function saveManual(string $token, string $owner, array $metadata, mixed $rows, array $outcomes = [], array $objectives = [], array $map = [], ?User $actor = null): string
    {
        $actor = $this->actor($actor);
        $objectives = app(ProgramOutcomes::class)->validateObjectives($objectives);
        $outcomes = app(ProgramOutcomes::class)->validate($outcomes, objectives: $objectives);
        Validator::make(['token' => $token, 'owner' => $owner], [
            'token' => ['required', 'uuid'], 'owner' => ['required', 'string'],
        ])->validate();
        $metadata = Validator::make($metadata, $this->manualMetadataRules())->validate();
        $rows = app(CourseIdentity::class)->validate($rows);
        $rows = $this->calculateManualUnits($this->validateRows($rows));
        $map = app(CurriculumMap::class)->validate($map, $rows, $outcomes, $objectives);
        foreach ($rows as &$row) {
            $row['source_page'] = null;
        }
        unset($row);
        // A signed, locked form token and session identity make retries idempotent.
        $id = 'manual-'.hash('sha256', $owner.'|'.$token);

        return Cache::lock('curriculum-save:'.$id, 30)->block(5, function () use ($id, $metadata, $rows, $outcomes, $objectives, $map, $actor) {
            if ($this->savedRecord($id) !== null) {
                return $id;
            }
            $program = collect(app(ProgramManifest::class)->reference()['programs'])->firstWhere('id', $metadata['program']);
            $record = [
                'id' => $id, 'program_id' => $program['id'], 'college_id' => $program['college_id'],
                'base_program_id' => $program['base_program_id'], 'base_program_name' => $program['base_program_name'],
                'major_key' => $program['major_name'] === null ? null : $program['id'], 'major_name' => $program['major_name'],
                'label' => $metadata['title'], 'effective_year' => ($metadata['effectiveYear'] ?? '') ?: null,
                'version' => 1, 'created_at' => now()->toIso8601String(),
                'source' => [
                    'kind' => 'manual', 'reference' => $metadata['sourceReference'] ?? null,
                    'filename' => null, 'sha256' => null, 'pages' => [], 'pdf_path' => null,
                ],
                'subjects' => $rows, 'program_outcomes' => $outcomes, 'extraction' => null,
                'curriculum_map' => $map,
                'program_objectives' => $objectives,
                'review_notes' => [], 'semester_totals' => [],
            ];

            return app(ProposalStore::class)->stage($record, $actor);
        });
    }

    /** Saves a reviewed PDF import as a database proposal and retains the PDF in sources/. */
    public function save(string $token, string $owner, mixed $rows, bool $unfinished = false, array $outcomes = [], array $objectives = [], array $map = [], ?User $actor = null): string
    {
        $actor = $this->actor($actor);
        $objectives = app(ProgramOutcomes::class)->validateObjectives($objectives);
        $outcomes = app(ProgramOutcomes::class)->validate($outcomes, objectives: $objectives);
        $draft = $this->draft($token, $owner);
        $metadata = Validator::make($draft['metadata'], $this->metadataRules())->validate();
        $rows = app(CourseIdentity::class)->validate($rows, $draft['extraction']['subjects'], $draft['id'], $unfinished);
        $rows = $unfinished ? $this->validateUnfinishedRows($rows) : $this->validateRows($rows, $draft['extraction']['pages']);
        $rows = app(ChecklistUnits::class)->validate($rows);
        $map = app(CurriculumMap::class)->validate($map, $rows, $outcomes, $objectives);

        return Cache::lock('curriculum-save:'.$draft['id'], 30)->block(5, function () use ($draft, $metadata, $rows, $unfinished, $outcomes, $objectives, $map, $actor) {
            $disk = Storage::disk('local');
            $existing = $this->savedRecord($draft['id']);
            if ($existing !== null) {
                if (($existing['draft_token'] ?? null) !== $draft['token']) {
                    throw ValidationException::withMessages(['pdf' => 'This PDF was already imported for this program.']);
                }
                return $draft['id'];
            }
            if (! $disk->exists($draft['path']) || hash_file('sha256', $disk->path($draft['path'])) !== $draft['sha256']) {
                throw ValidationException::withMessages(['pdf' => 'The source upload is unavailable. Extract the PDF again.']);
            }
            $program = collect(app(ProgramManifest::class)->reference()['programs'])->firstWhere('id', $metadata['program']);
            $record = [
                'id' => $draft['id'], 'draft_token' => $draft['token'], 'reviewed' => ! $unfinished,
                'program_id' => $program['id'], 'college_id' => $program['college_id'],
                'base_program_id' => $program['base_program_id'], 'base_program_name' => $program['base_program_name'],
                'major_key' => $program['major_name'] === null ? null : $program['id'], 'major_name' => $program['major_name'],
                'label' => $metadata['title'], 'effective_year' => ($metadata['effectiveYear'] ?? '') ?: null,
                // Every upload starts a distinct curriculum at version 1; no auto-increment or activation.
                'version' => 1, 'created_at' => now()->toIso8601String(),
                'source' => [
                    'filename' => $draft['filename'], 'sha256' => $draft['sha256'],
                    'pages' => $draft['extraction']['pages'],
                    'pdf_path' => 'curriculum-imports/sources/'.$draft['id'].'.pdf',
                ],
                'subjects' => $rows,
                'program_outcomes' => $outcomes,
                'program_objectives' => $objectives,
                'curriculum_map' => $map,
                'extraction' => $draft['extraction'],
                'review_notes' => $draft['extraction']['review_notes'],
                'semester_totals' => $draft['extraction']['semester_totals'],
            ];
            // Retain the PDF before saving the row: Publisher::plan() checks its checksum.
            // Remember whether this save created the file, so a failure never deletes
            // a PDF that was already there.
            $sourcePath = $record['source']['pdf_path'];
            $createdSource = ! $disk->exists($sourcePath);
            if ($createdSource && ! $disk->copy($draft['path'], $sourcePath)) {
                throw new \RuntimeException('Unable to retain curriculum source.');
            }
            try {
                app(ProposalStore::class)->stage($record, $actor, $unfinished);
            } catch (\Throwable $exception) {
                if ($createdSource) {
                    $disk->delete($sourcePath);
                }
                throw $exception;
            }
            $disk->delete($draft['path']);

            return $draft['id'];
        });
    }

    /** The saved record for an ID (open, removed, or published), or null when nothing is saved yet. */
    private function savedRecord(string $id): ?array
    {
        $saved = CurriculumPublication::query()->where('record_id', $id)->first()
            ?? CurriculumProposal::query()->where('record_id', $id)->first();

        return $saved?->source_record;
    }

    private function actor(?User $actor): User
    {
        $actor ??= auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    public function appendToCatalog(array $catalog): array
    {
        $snapshots = app(Snapshots::class);
        $publications = $snapshots->all();
        $activeRecordIds = $snapshots->active($publications)->keyBy('record_id')->all();
        $records = $publications->map(fn ($publication) => $publication->source_record)->all();
        // Same canView() rule, with the user's assignment rows loaded once for the whole list.
        $canView = request()->route() ? app(AccessScope::class)->viewChecker(auth()->user()) : null;
        $permittedRecords = collect($records)->filter(fn ($record) => empty($record['removed_at'])
            && (! $canView || $canView($record)))
            ->keyBy('id')->all();
        $activeRecords = array_intersect_key($permittedRecords, $activeRecordIds);
        // The first open proposal (in list order) for each series, found in one pass instead of
        // searching every record once per curriculum (cleanup Step 5).
        $proposalBySeries = [];
        foreach ($permittedRecords as $item) {
            if ($item['is_proposal'] ?? false) {
                $proposalBySeries[$item['series_id'] ?? $item['id']] ??= $item['id'];
            }
        }
        $latestVersions = [];
        foreach ($activeRecords as $candidate) {
            $series = $candidate['series_id'] ?? $candidate['id'];
            if (! isset($latestVersions[$series]) || (int) ($candidate['version'] ?? 0) > (int) ($latestVersions[$series]['version'] ?? 0)) {
                $latestVersions[$series] = $candidate;
            }
        }
        foreach ($activeRecords as $record) {
            $latest = $latestVersions[$record['series_id'] ?? $record['id']];
            $proposal = $record['is_proposal'] ?? false;
            $versionLabel = $proposal ? 'Proposal' : 'V'.$record['version'];
            $manual = ($record['source']['kind'] ?? 'pdf') === 'manual';
            $program = collect($catalog['programs'])->firstWhere('id', $record['program_id']);
            // Resolve older records by their unchanged inventory entry; do not rewrite stored files.
            $majorName = array_key_exists('major_name', $record) ? $record['major_name'] : ($program['major_name'] ?? null);
            $baseProgramName = $record['base_program_name'] ?? $program['base_program_name'] ?? null;
            $catalog['has_imports'] = true;
            $catalog['curricula'][] = [
                'id' => $record['id'], 'program_id' => $record['program_id'], 'college_id' => $record['college_id'],
                'series_id' => $record['series_id'] ?? $record['id'],
                'is_proposal' => $proposal, 'proposal_owner_id' => $record['proposal_owner_id'] ?? null,
                'reviewed' => $record['reviewed'] ?? true,
                'edit_count' => $record['edit_count'] ?? 0, 'returned_edit_count' => $record['returned_edit_count'] ?? 0,
                'proposal_id' => $proposalBySeries[$record['series_id'] ?? $record['id']] ?? null,
                'approval_status' => $record['approval_status'] ?? 'draft',
                'created_at' => $record['created_at'] ?? null,
                'edited_at' => $record['edited_at'] ?? $record['created_at'] ?? null,
                'approval_remarks' => $record['approval_remarks'] ?? null,
                'approval_feedback' => app(Remarks::class)->collect($record, $permittedRecords),
                'newer_version_id' => (int) ($latest['version'] ?? 1) > (int) ($record['version'] ?? 1) ? $latest['id'] : null,
                'newer_version_number' => $latest['version'] ?? 1,
                'newer_version_status' => $latest['approval_status'] ?? 'draft',
                'base_program_id' => $record['base_program_id'] ?? $program['base_program_id'] ?? $record['program_id'],
                'base_program_name' => $baseProgramName, 'major_name' => $majorName,
                'effective_year' => $record['effective_year'], 'version' => $record['version'],
                'review_token' => \App\Services\Curriculum\Approval\ReviewManagement::token($record),
                'label' => $record['label'].' ('.$versionLabel.')', 'imported' => true,
                'source_kind' => $manual ? 'manual' : 'pdf',
                'source_name' => $manual ? ($record['source']['reference'] ?: 'Manual entry') : $record['source']['filename'],
                'source_note' => $manual ? 'Manually entered Program of Study checklist. No source PDF is attached.'
                    : 'Uploaded Program of Study, PDF pages '.implode(', ', $record['source']['pages']).'.',
                'metadata_note' => $proposal ? 'Draft proposal. OLOI approval creates the official version; saving progress does not consume a version number.'
                    : 'Version '.$record['version'].' for this curriculum. Approval does not automatically activate a curriculum.',
                'review_notes' => $record['review_notes'],
                'printed_semester_totals' => $record['semester_totals'],
                'program_outcomes' => $record['program_outcomes'] ?? [],
                'program_objectives' => $record['program_objectives'] ?? [],
                'curriculum_map' => $record['curriculum_map'] ?? [],
            ];
            foreach ($record['subjects'] as $index => $row) {
                $catalog['subjects'][] = [
                    ...$row,
                    'id' => $record['id'].':'.$index, 'curriculum_id' => $record['id'],
                    'program_id' => $record['program_id'], 'college_id' => $record['college_id'],
                    'major_name' => $majorName,
                    'department_id' => 'unassigned', 'effective_year' => $record['effective_year'],
                    'version' => $record['version'], 'curriculum_label' => $record['label'].' ('.$versionLabel.')',
                    'position' => $index + 1, 'provenance' => $manual ? 'Manual entry' : 'Uploaded PDF checklist',
                    'prerequisite_units' => null, 'class_type' => null, 'lab_type' => null,
                ];
            }
        }

        if ($catalog['has_imports'] ?? false) {
            $catalog['message'] = 'Draft proposals can be saved and reviewed before submission. Only OLOI approval creates an official version; activation is separate.';
        }

        return $catalog;
    }
}
