<?php

namespace App\Services\Curriculum\Revision;

use App\Data\Curriculum\ChecklistSubmission;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\Program;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\ChangeLog\ChangeSummary;
use App\Services\Curriculum\Import\ManualDraftIdentity;
use App\Services\Curriculum\Publication\OadDetailsService;
use App\Services\Curriculum\Validation\ChecklistRows;
use App\Services\Curriculum\Validation\ChecklistUnits;
use App\Services\Curriculum\Validation\CourseIdentity;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RevisionService
{
    public function __construct(
        private readonly ChecklistRows $checklistRows,
        private readonly Snapshots $snapshots,
        private readonly ManualDraftIdentity $manualDraftIdentity,
        private readonly AccessScope $accessScope,
        private readonly CourseIdentity $courseIdentity,
        private readonly ChecklistUnits $checklistUnits,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
        private readonly ChangeLog $changeLog,
        private readonly ChangeSummary $changeSummary,
        private readonly SemesterComments $semesterComments,
        private readonly OadDetailsService $oadDetails,
    ) {
    }

    /** Resume an existing proposal instead of starting another revision of its source. */
    public function editingRecord(User $actor, string $id): array
    {
        $saved = $this->find($id);
        Gate::forUser($actor)->authorize('edit', $saved); // CurriculumPolicy::edit
        $record = $saved->record();
        if ($record['is_proposal'] ?? false) {
            return $record;
        }

        $proposal = CurriculumProposal::open()->where('open_series_id', $record['series_id'] ?? $id)->first();
        if ($proposal) {
            Gate::forUser($actor)->authorize('edit', $proposal);

            return $proposal->record();
        }

        return $record;
    }

    /** The record to edit (see Snapshots::find). */
    public function find(string $id): CurriculumPublication|CurriculumProposal
    {
        return $this->snapshots->find($id);
    }

    /** Saves edits as a proposal in the same series (one open proposal per series), refusing stale or newer-version edits. */
    public function save(string $parentId, ChecklistSubmission $submission, bool $unfinished = false, ?int $expectedRevision = null): string
    {
        $this->manualDraftIdentity->resolve($submission->draftToken, $submission->owner);
        $source = $this->find($parentId);

        return DB::connection(config('curriculum.connection'))->transaction(function () use ($source, $parentId, $submission, $unfinished, $expectedRevision) {
            Program::whereKey($source->course_id)->lockForUpdate()->firstOrFail();
            $source = $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
            abort_if($source->removed_at !== null || ($source instanceof CurriculumProposal && $source->official_record_id !== null), 409);
            $original = $source->record();
            abort_unless($this->accessScope->canEdit(auth()->user(), $original), 403);
            if ($source instanceof CurriculumProposal && $expectedRevision !== (int) $original['edit_count']) {
                throw ValidationException::withMessages(['rows' => 'This draft changed in another window. Reload before saving.']);
            }
            $series = $original['series_id'] ?? $parentId;
            if (! $source instanceof CurriculumProposal) {
                $open = CurriculumProposal::open()->where('open_series_id', $series)->first();
                if ($open) {
                    abort_unless($this->accessScope->canEdit(auth()->user(), $open->record()), 403);
                    throw ValidationException::withMessages(['rows' => 'A proposal already exists. Open the saved proposal to continue editing.']);
                }
                $newer = CurriculumPublication::officialVersions((int) $source->course_id, $series)
                    ->contains(fn ($publication) => (int) $publication->version > (int) ($original['version'] ?? 0));
                if ($newer) {
                    throw ValidationException::withMessages(['rows' => 'A newer approved version exists. Open it before proposing changes.']);
                }
            }
            $identitySource = $original['subjects'];
            foreach ($identitySource as $index => $row) {
                if (in_array($row['row_key'] ?? '', $original['unassigned_identity_keys'] ?? [], true)) {
                    unset($identitySource[$index]);
                }
            }
            $rows = $this->courseIdentity->validate(
                $submission->rows,
                $identitySource,
                $parentId,
                $unfinished,
                $this->prefixLockedIndexes($original),
            );
            if ($unfinished) {
                $rows = $this->checklistRows->validateUnfinished($rows);
            }
            $rows = $this->checklistUnits->validate($rows, calculate: true, unfinished: $unfinished);
            if (! $unfinished) {
                $rows = $this->checklistRows->validate(
                    $rows,
                    ($original['source']['kind'] ?? '') === 'manual' ? null : $original['source']['pages'],
                    true,
                );
            }
            $record = $original;
            $record['program_objectives'] = $this->programOutcomes->validateObjectives(
                $submission->programObjectives ?? $original['program_objectives'] ?? [],
            );
            $record['program_outcomes'] = $this->programOutcomes->validate(
                $submission->programOutcomes ?? $original['program_outcomes'] ?? [],
                objectives: $record['program_objectives'],
            );
            $record['subjects'] = $rows;
            $record['curriculum_map'] = $this->curriculumMap->validate(
                $submission->curriculumMap ?? $original['curriculum_map'] ?? [],
                $rows,
                $record['program_outcomes'],
                $record['program_objectives'],
            );
            $record['label'] = $submission->metadata['title'] ?? '';
            $record['effective_year'] = ($submission->metadata['effectiveYear'] ?? '') ?: null;
            // The Chair's semester notes; null when the client sent none (they stay as they are). A save that only
            // changes notes is accepted, but it is not a correction: edit_count stays, so a returned curriculum
            // still needs a checklist change before it can be resubmitted.
            $notes = $submission->semesterNotes === null ? null : $this->semesterComments->normalize($submission->semesterNotes, $rows);
            $notesChanged = $notes !== null && $notes != $this->semesterComments->forEditing($original);
            $changed = $this->content($record) != $this->content($original);
            if (! $changed && ! $notesChanged && (! $source instanceof CurriculumProposal || (ApprovalStatus::of($original) === ApprovalStatus::RETURNED
                && ($original['edit_count'] ?? 0) <= ($original['returned_edit_count'] ?? 0)))) {
                throw ValidationException::withMessages(['rows' => 'No changes to save. Edit the curriculum before saving corrections.']);
            }
            if ($source instanceof CurriculumProposal) {
                $proposal = $source;
            } else {
                $id = explode('-', $parentId)[0].'-'.hash('sha256', $series.'|proposal|'.Str::uuid());
                $proposal = new CurriculumProposal([
                    'record_id' => $id, 'course_id' => $source->course_id, 'major_id' => $source->major_id,
                    'open_series_id' => $series,
                ]);
                $record['id'] = $id;
                $record['series_id'] = $series;
                $record['revision_of'] = $parentId;
                $record['base_version'] = $original['version'];
                $record['proposal_owner_id'] = (string) auth()->id();
                $record['created_at'] = now()->toIso8601String();
                $record['approval_status'] = ApprovalStatus::DRAFT;
                $record['edit_count'] = 0;
                unset($record['approval_history'], $record['approval_remarks']);
            }
            $record['is_proposal'] = true;
            $record['unassigned_identity_keys'] = array_values(array_filter(array_map(
                static fn ($row) => empty($row['code']) ? ($row['row_key'] ?? null) : null,
                $rows,
            )));
            $record['version'] = null;
            $record['reviewed'] = ! $unfinished;
            $record['edit_count'] = (int) ($record['edit_count'] ?? 0) + ($changed ? 1 : 0);
            $record['edited_at'] = now()->toIso8601String();
            $proposal->source_record = $record;
            $proposal->save();
            // An older (non-proposal) curriculum that is a draft or that OLOI returned keeps its edits in this new
            // proposal, so its semester notes move along. OAD details move only with a returned curriculum's
            // corrections. A revision of an approved curriculum starts without notes.
            if (! $source instanceof CurriculumProposal) {
                $sourceStatus = ApprovalStatus::of($original);
                if (in_array($sourceStatus, [ApprovalStatus::DRAFT, ApprovalStatus::RETURNED], true)) {
                    $this->semesterComments->copy($parentId, $proposal->record_id);
                }
                if ($sourceStatus === ApprovalStatus::RETURNED) {
                    $this->oadDetails->copy($parentId, $proposal->record_id);
                }
            }
            // A save without content changes (for example only finishing an unfinished draft) is not logged, unless
            // it starts a proposal (possible when only the notes changed).
            $startsProposal = ! $source instanceof CurriculumProposal;
            if ($changed || $startsProposal) {
                $this->changeLog->add($proposal, auth()->user(), $startsProposal ? ChangeLog::START_PROPOSAL : ChangeLog::EDIT, [
                    ...($startsProposal ? ['from_version' => $original['version'] ?? null] : []),
                    ...$this->changeSummary->between($original, $record),
                    ...($unfinished ? ['unfinished' => true] : []),
                ]);
            }
            if ($notes !== null) {
                $this->semesterComments->sync($proposal, auth()->user(), $notes);
            }

            return $proposal->record_id;
        });
    }

    /**
     * Positions in $record['subjects'] whose alphabetic prefix is locked: the subjects already in an approved version.
     * A curriculum that has never been approved locks nothing, so a misread prefix (ENTREF for ENTREP) can be
     * corrected. A subject matches an approved one by its row_key or its code; a subject without a row_key (saved
     * before row keys existed) stays locked whenever an approved version exists.
     */
    public function prefixLockedIndexes(array $record): array
    {
        $approved = $this->approvedSubjects($record);
        if ($approved === null) {
            return [];
        }
        $approvedKeys = array_filter(array_column($approved, 'row_key'));
        $approvedCodes = array_column($approved, 'code');
        $locked = [];
        foreach ($record['subjects'] as $index => $row) {
            if (in_array($row['row_key'] ?? '', $record['unassigned_identity_keys'] ?? [], true)) {
                continue;
            }
            if (empty($row['row_key']) || in_array($row['row_key'], $approvedKeys, true)
                || in_array($row['code'] ?? null, $approvedCodes, true)) {
                $locked[] = $index;
            }
        }

        return $locked;
    }

    /** The subjects of the approved version $record is or descends from; null when there is none. */
    private function approvedSubjects(array $record): ?array
    {
        $seen = [];
        while (ApprovalStatus::of($record) !== ApprovalStatus::APPROVED) {
            $parentId = $record['revision_of'] ?? null;
            if ($parentId === null || isset($seen[$parentId])) {
                return null;
            }
            $seen[$parentId] = true;
            $parent = CurriculumPublication::where('record_id', $parentId)->first();
            if ($parent === null) {
                return null;
            }
            $record = $parent->record();
        }

        return $record['subjects'] ?? [];
    }

    private function content(array $record): array
    {
        $positions = [];
        foreach ($record['subjects'] as $index => $row) {
            if (isset($row['row_key'])) {
                $positions[$row['row_key']] = $index;
            }
        }
        $rows = array_map(static fn ($row) => [
            ...array_intersect_key($row, array_flip(ChecklistRows::FIELDS)),
            'prerequisite_subjects' => array_map(static fn ($key) => $positions[$key] ?? $key, $row['prerequisite_subjects'] ?? []),
            'prerequisite_text' => $row['prerequisite_text'] ?? $row['prerequisites'] ?? null,
        ], $record['subjects']);

        $objectives = array_replace([
            'number' => '', 'outcome_number' => '', 'title' => 'Program Educational Objectives',
            'introduction' => '', 'outcome_introduction' => '', 'items' => [],
        ], $record['program_objectives'] ?? []);
        $programName = $record['base_program_name'] ?? $record['program_id'] ?? 'the selected program';
        $objectives['sections'] ??= $this->programOutcomes->legacySections($record['program_outcomes'] ?? [], $programName);
        $outcomes = $this->programOutcomes->forDisplay($record['program_outcomes'] ?? [], $programName, $objectives['sections']);

        return [$record['label'], $record['effective_year'] ?? null, $rows, $outcomes, $objectives, $record['curriculum_map'] ?? []];
    }
}
