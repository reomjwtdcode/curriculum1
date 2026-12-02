<?php

namespace App\Services\Curriculum\Import;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\Draft\ProposalStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Validation\ChecklistRows;
use App\Services\Curriculum\Validation\ChecklistUnits;
use App\Services\Curriculum\Validation\CourseIdentity;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\EffectiveYear;
use App\Services\Curriculum\Validation\Filename;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Saves new curricula: the PDF upload preview, reviewed PDF imports, and manual entries. */
class ImportStore
{
    public function __construct(
        private readonly ChecklistRows $checklistRows,
        private readonly AccessScope $access,
        private readonly ProgramManifest $programManifest,
        private readonly Filename $filename,
        private readonly Snapshots $snapshots,
        private readonly ProgramOfStudyExtractor $programOfStudyExtractor,
        private readonly CourseIdentity $courseIdentity,
        private readonly ChecklistUnits $checklistUnits,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
        private readonly ProposalStore $proposalStore,
        private readonly SemesterComments $semesterComments,
        private readonly EffectiveYear $effectiveYears,
    ) {
    }

    /** Validation rules for the PDF import's curriculum details. */
    public function metadataRules(): array
    {
        $programs = $this->programManifest->reference()['programs'];

        return [
            'program' => ['required', 'string', Rule::in(array_column($programs, 'id'))],
            'title' => ['required', 'string', 'max:180'],
            'effectiveYear' => $this->effectiveYears->rules(),
            'startPage' => ['nullable', 'required_with:endPage', 'integer', 'min:1', 'max:150'],
            'endPage' => ['nullable', 'required_with:startPage', 'integer', 'gte:startPage', 'max:150'],
        ];
    }

    /** Checks and reads an uploaded PDF, keeps it privately, and returns its rows for review (refuses duplicates). */
    public function preview(UploadedFile $pdf, array $metadata, string $owner): array
    {
        $metadata = Validator::make($metadata, $this->metadataRules())->validate();
        // The one program access check for the preview, before the PDF is read, hashed, stored or extracted.
        abort_unless($this->access->canCreate($this->actor(null), $metadata['program']), 403);
        Validator::make(['pdf' => $pdf], [
            'pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('curriculum_imports.max_kilobytes')],
        ])->validate();
        if (strtolower($pdf->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['pdf' => 'Choose a file with the .pdf extension.']);
        }
        $programs = collect($this->programManifest->reference()['programs']);
        $program = $programs->firstWhere('id', $metadata['program']);
        // The program's majors: with No major / track chosen, a file named for one of them is refused.
        $majors = $programs->where('base_program_id', $program['base_program_id'])->whereNotNull('major_name')->values()->all();
        $this->filename->validate($pdf->getClientOriginalName(), $program, $majors);
        $hash = hash_file('sha256', $pdf->getRealPath());
        foreach ($this->snapshots->all() as $active) {
            $record = $active->record();
            if (($record['program_id'] ?? null) === $metadata['program'] && ($record['source']['sha256'] ?? null) === $hash) {
                throw ValidationException::withMessages([
                    'pdf' => 'This PDF has an existing curriculum version for this program. Open it or remove its remaining versions before reimporting.',
                ]);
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
                throw ValidationException::withMessages([
                    'pdf' => 'This PDF has already been imported for this program. Open its existing curriculum instead.',
                ]);
            }
            $id = 'import-'.hash('sha256', $id.'|replacement');
        }
        $result = $this->programOfStudyExtractor->extract(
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
            'subjects' => $this->courseIdentity->editorRows($id, $result['subjects']),
        ];
    }

    /** The PDF preview saved for this token, if it belongs to this session. */
    public function draft(string $token, string $owner): array
    {
        $draft = Cache::get('curriculum-import:'.$token);
        if (! is_array($draft) || ! hash_equals($draft['owner'], $owner)) {
            throw ValidationException::withMessages(['pdf' => 'The preview expired or belongs to another session. Extract the PDF again.']);
        }

        return $draft;
    }

    /** Validation rules for the manual entry's curriculum details. */
    public function manualMetadataRules(): array
    {
        return [
            ...array_intersect_key($this->metadataRules(), array_flip(['program', 'title', 'effectiveYear'])),
            'sourceReference' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function calculateManualUnits(array $rows): array
    {
        return $this->checklistUnits->validate($rows, calculate: true);
    }

    /**
     * Saves a manual curriculum as a database proposal, with the Chair's semester notes ("{year}-{semester}" =>
     * text). Retrying the same form returns the same ID.
     */
    public function saveManual(
        string $token,
        string $owner,
        array $metadata,
        mixed $rows,
        array $outcomes = [],
        array $objectives = [],
        array $map = [],
        ?User $actor = null,
        array $notes = [],
    ): string {
        $actor = $this->actor($actor);
        $objectives = $this->programOutcomes->validateObjectives($objectives);
        $outcomes = $this->programOutcomes->validate($outcomes, objectives: $objectives);
        Validator::make(['token' => $token, 'owner' => $owner], [
            'token' => ['required', 'uuid'], 'owner' => ['required', 'string'],
        ])->validate();
        $metadata = Validator::make($metadata, $this->manualMetadataRules())->validate();
        $rows = $this->courseIdentity->validate($rows);
        $rows = $this->calculateManualUnits($this->checklistRows->validate($rows));
        $map = $this->curriculumMap->validate($map, $rows, $outcomes, $objectives);
        $notes = $this->semesterComments->normalize($notes, $rows);
        foreach ($rows as &$row) {
            $row['source_page'] = null;
        }
        unset($row);
        // A signed, locked form token and session identity make retries idempotent.
        $id = 'manual-'.hash('sha256', $owner.'|'.$token);

        return Cache::lock('curriculum-save:'.$id, 30)->block(5, function () use ($id, $metadata, $rows, $outcomes, $objectives, $map, $actor, $notes) {
            if ($this->savedRecord($id) !== null) {
                return $id;
            }
            $program = collect($this->programManifest->reference()['programs'])->firstWhere('id', $metadata['program']);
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

            return $this->proposalStore->stage($record, $actor, notes: $notes);
        });
    }

    /** Saves a reviewed PDF import as a database proposal (with its semester notes) and retains the PDF in sources/. */
    public function save(
        string $token,
        string $owner,
        mixed $rows,
        bool $unfinished = false,
        array $outcomes = [],
        array $objectives = [],
        array $map = [],
        ?User $actor = null,
        array $notes = [],
    ): string {
        $actor = $this->actor($actor);
        $objectives = $this->programOutcomes->validateObjectives($objectives);
        $outcomes = $this->programOutcomes->validate($outcomes, objectives: $objectives);
        $draft = $this->draft($token, $owner);
        $metadata = Validator::make($draft['metadata'], $this->metadataRules())->validate();
        // Rows read from the PDF were never approved, so a misread prefix can still be corrected.
        $rows = $this->courseIdentity->validate($rows, $draft['extraction']['subjects'], $draft['id'], $unfinished, lockedIndexes: []);
        $rows = $unfinished ? $this->checklistRows->validateUnfinished($rows) : $this->checklistRows->validate($rows, $draft['extraction']['pages']);
        $rows = $this->checklistUnits->validate($rows);
        $map = $this->curriculumMap->validate($map, $rows, $outcomes, $objectives);
        $notes = $this->semesterComments->normalize($notes, $rows);

        return Cache::lock('curriculum-save:'.$draft['id'], 30)->block(5, function () use (
            $draft,
            $metadata,
            $rows,
            $unfinished,
            $outcomes,
            $objectives,
            $map,
            $actor,
            $notes,
        ) {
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
            $program = collect($this->programManifest->reference()['programs'])->firstWhere('id', $metadata['program']);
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
                $this->proposalStore->stage($record, $actor, $unfinished, $notes);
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

        return $saved?->record();
    }

    private function actor(?User $actor): User
    {
        $actor ??= auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
