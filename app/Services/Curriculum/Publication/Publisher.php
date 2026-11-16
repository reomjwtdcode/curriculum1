<?php

namespace App\Services\Curriculum\Publication;

use App\Data\Curriculum\PublicationPlan;
use App\Models\Cais\Curriculum;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Major;
use App\Models\Cais\Program;
use App\Models\Cais\Subject;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Reference\ProgramManifest;
use App\Services\Curriculum\Reference\ProgramMappings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Explicit publication only: never called by the live catalog as a fallback. */
class Publisher
{
    public function __construct(private readonly ImportStore $store, private readonly ProgramManifest $manifest)
    {
    }

    public function plan(string $recordId, bool $retainRemoved = false, ?array $snapshot = null, bool $unfinished = false): PublicationPlan
    {
        Validator::make(['record' => $recordId], ['record' => ['required', 'regex:/^(manual|import)-[a-f0-9]{64}$/']])->validate();
        $disk = Storage::disk('local');
        $path = 'curriculum-imports/records/'.$recordId.'.json';
        if ($snapshot === null && ! $disk->exists($path)) {
            $this->reject('Saved curriculum record was not found.');
        }
        $raw = $snapshot === null ? $disk->get($path) : json_encode($snapshot, JSON_THROW_ON_ERROR);
        $record = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        Validator::make($record, [
            'id' => ['required', 'in:'.$recordId], 'program_id' => ['required', 'string'],
            'label' => ['required', 'string', 'max:180'], 'version' => ['required', 'integer', 'min:1'],
            'effective_year' => ['nullable', 'string', 'max:32'],
            'subjects' => ['present', 'array', $unfinished ? 'min:0' : 'min:1', 'max:500'], 'source' => ['required', 'array'],
        ])->validate();
        if (! $retainRemoved && ! empty($record['removed_at'])) {
            $this->reject('Removed curricula cannot be published.');
        }
        $entry = collect($this->manifest->reference()['programs'])->firstWhere('id', $record['program_id']);
        $mapping = $entry ? app(ProgramMappings::class)->program($entry) : null;
        if (! $entry || ! is_array($mapping) || ! array_key_exists('major_id', $mapping)) {
            $this->reject('Confirm the program and major mapping in curriculum_publication.php first.');
        }
        Validator::make($mapping, ['course_id' => ['required', 'integer', 'min:1', 'max:2147483647'], 'major_id' => ['nullable', 'integer', 'min:1']])->validate();
        $courseId = (int) $mapping['course_id'];
        $majorId = $mapping['major_id'] === null ? null : (int) $mapping['major_id'];
        if (($entry['major_name'] === null) !== ($majorId === null)) {
            $this->reject('The major mapping must match the selected manifest specialization.');
        }
        $this->checkMapping($courseId, $majorId);
        $rows = $unfinished ? $this->store->validateUnfinishedRows($record['subjects'])
            : $this->store->validateRows($record['subjects'], str_starts_with($recordId, 'import-') ? ($record['source']['pages'] ?? []) : null, isset($record['revision_of']));
        foreach ($rows as $index => $row) {
            if ((float) $row['units'] !== (float) (int) $row['units']) {
                $this->reject('Row '.($index + 1).': CAIS currently stores integer subject units; fractional units need a schema decision.');
            }
            if (mb_strlen($row['prerequisites'] ?? '') > 255) {
                $this->reject('Row '.($index + 1).': prerequisite text exceeds the current CAIS 255-character field.');
            }
        }
        if (str_starts_with($recordId, 'import-')) {
            $sourcePath = 'curriculum-imports/sources/'.($record['series_id'] ?? $recordId).'.pdf';
            if (($record['source']['pdf_path'] ?? null) !== $sourcePath || ! $disk->exists($sourcePath)
                || hash_file('sha256', $disk->path($sourcePath)) !== ($record['source']['sha256'] ?? null)) {
                $this->reject('The retained PDF is missing or its checksum differs from the saved source.');
            }
        }

        return new PublicationPlan($record, hash('sha256', $raw), $courseId, $majorId);
    }

    public function publish(string $recordId, bool $retainRemoved = false, ?array $approvedRecord = null): int
    {
        if (! config('curriculum_publication.enabled')) {
            $this->reject('Database publication is disabled. Review the target and mappings before enabling it.');
        }

        return DB::connection(config('curriculum.connection'))->transaction(function () use ($recordId, $retainRemoved, $approvedRecord) {
            $plan = $this->plan($recordId, $retainRemoved, $approvedRecord);
            if (! $retainRemoved && ($plan->record['approval_status'] ?? '') !== 'approved') {
                $this->reject('Save a proposal and obtain OLOI approval before creating an official version.');
            }
            // Serialize publications per program. Unique record_id is the final duplicate guard.
            $program = Program::query()->whereKey($plan->courseId)->lockForUpdate()->firstOrFail();
            $this->checkMapping($plan->courseId, $plan->majorId);
            $existing = CurriculumPublication::query()->where('record_id', $recordId)->first();
            if ($existing) {
                if (! $retainRemoved && $existing->removed_at !== null) {
                    $this->reject('This curriculum was withdrawn. Start a new entry to create another curriculum.');
                }
                if ($existing->record_hash !== $plan->hash || (int) $existing->course_id !== $plan->courseId
                    || ($existing->major_id === null ? null : (int) $existing->major_id) !== $plan->majorId) {
                    $this->reject('This record was already published with different content or mappings. Create a new curriculum instead.');
                }

                return (int) $existing->curriculum_id;
            }
            $record = $plan->record;
            $this->checkRevision($record, $plan->courseId);
            $curriculum = Curriculum::query()->create([
                'code' => $record['label'],
                'approved_date' => ($record['approval_status'] ?? '') === 'approved' ? now()->toDateString() : null,
            ]);
            CurriculumVersion::query()->create([
                'curriculum_id' => $curriculum->id, 'course_id' => $plan->courseId,
                'effective_year' => $record['effective_year'] ?? null, 'version_number' => $record['version'], 'status' => 0,
            ]);
            $subjectIds = [];
            foreach ($record['subjects'] as $row) {
                $subject = Subject::query()->create([
                    'curriculum_id' => $curriculum->id, 'course_id' => $plan->courseId,
                    'college_id' => $program->college_id, 'code' => $row['code'], 'description' => $row['title'],
                    'units' => $row['units'], 'year' => $row['year_level'], 'semester' => $row['semester'],
                    'pre_req_subject' => $row['prerequisites'],
                ]);
                $subjectIds[] = $subject->id;
            }
            $publication = CurriculumPublication::query()->create([
                'record_id' => $recordId, 'record_hash' => $plan->hash, 'curriculum_id' => $curriculum->id,
                'course_id' => $plan->courseId, 'major_id' => $plan->majorId,
                'source_record' => $record, 'subject_ids' => $subjectIds,
            ]);
            if (! empty($record['removed_at'])) {
                $publication->removed_at = \Carbon\Carbon::parse($record['removed_at']);
                $publication->save();
            }

            return (int) $curriculum->id;
        }, 3);
    }

    public function checkRevision(array $record, int $courseId): void
    {
        if ($record['approved_proposal'] ?? false) {
            $series = $record['series_id'] ?? $record['id'];
            $approved = CurriculumPublication::where('course_id', $courseId)->whereNull('removed_at')->get()->filter(function ($publication) use ($series) {
                $source = $publication->source_record;
                return ($source['series_id'] ?? $source['id']) === $series
                    && (($source['approval_status'] ?? '') === 'approved' || ! empty($source['approval_reset_at']));
            });
            $latest = $approved->sortByDesc(fn ($publication) => (int) $publication->source_record['version'])->first();
            if ((int) $record['version'] !== (int) ($latest?->source_record['version'] ?? 0) + 1) {
                $this->reject('The official version changed. Refresh the proposal before approving it.');
            }
            if (isset($record['revision_of'])) {
                $parent = CurriculumPublication::where('record_id', $record['revision_of'])->where('course_id', $courseId)->whereNull('removed_at')->firstOrFail();
                $source = $parent->source_record;
                if ($record['program_id'] !== $source['program_id'] || $this->canonicalSource($record['source']) !== $this->canonicalSource($source['source'])
                    || $series !== ($source['series_id'] ?? $source['id'])
                    || ($latest && (int) ($record['base_version'] ?? 0) < (int) $latest->source_record['version'])) {
                    $this->reject('The proposal must be based on the latest approved curriculum and retain its source and program.');
                }
            }
            return;
        }
        if ((int) $record['version'] === 1) {
            if (isset($record['revision_of']) || isset($record['series_id'])) {
                $this->reject('A new curriculum cannot claim an existing version series.');
            }

            return;
        }
        $parent = CurriculumPublication::query()->where('record_id', $record['revision_of'] ?? '')
            ->where('course_id', $courseId)->whereNull('removed_at')->lockForUpdate()->first();
        $source = $parent?->source_record;
        if (! $source || ($record['series_id'] ?? null) !== ($source['series_id'] ?? $source['id'])
            || $record['program_id'] !== $source['program_id']
            || (int) $record['version'] !== (int) $source['version'] + 1
            || $this->canonicalSource($record['source']) !== $this->canonicalSource($source['source'])) {
            $this->reject('The revision must retain its program, source and parent version.');
        }
        foreach (CurriculumPublication::query()->where('course_id', $courseId)->whereNull('removed_at')->get() as $publication) {
            $other = $publication->source_record;
            if (($other['series_id'] ?? $other['id']) === $record['series_id']
                && (int) $other['version'] >= (int) $record['version']) {
                $this->reject('A newer version already exists. Open it and apply your changes there.');
            }
        }
    }

    /** JSON objects may be read back in a different key order; list order and value types still matter. */
    private function canonicalSource(array $source): array
    {
        foreach ($source as &$value) {
            if (is_array($value)) {
                $value = $this->canonicalSource($value);
            }
        }
        unset($value);
        if (! array_is_list($source)) {
            ksort($source, SORT_STRING);
        }

        return $source;
    }

    private function checkMapping(int $courseId, ?int $majorId): void
    {
        if (! Program::query()->whereKey($courseId)->exists()
            || ($majorId !== null && Major::query()->whereKey($majorId)->where('course_id', $courseId)->count() !== 1)) {
            $this->reject('The mapped CAIS program does not exist or the major does not belong to it.');
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['publication' => $message]);
    }
}
