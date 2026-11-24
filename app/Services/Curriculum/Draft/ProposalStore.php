<?php

namespace App\Services\Curriculum\Draft;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\Program;
use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Approval\SemesterComments;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Publication\Publisher;
use App\Services\Curriculum\Validation\ChecklistRows;
use App\Services\Curriculum\Validation\ChecklistUnits;
use App\Services\Curriculum\Validation\CourseIdentity;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProposalStore
{
    public function __construct(
        private readonly ChecklistRows $checklistRows,
        private readonly Publisher $publisher,
        private readonly AccessScope $accessScope,
        private readonly CurriculumMap $curriculumMap,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CourseIdentity $courseIdentity,
        private readonly ChecklistUnits $checklistUnits,
        private readonly ChangeLog $changeLog,
        private readonly SemesterComments $semesterComments,
    ) {
    }

    /**
     * Saves a newly entered or imported record as a draft proposal (no JSON file involved), with the Chair's
     * semester notes from SemesterComments::normalize(). A retry of an already saved record changes nothing.
     */
    public function stage(array $record, User $actor, bool $unfinished = false, array $notes = []): string
    {
        $plan = $this->publisher->plan($record, unfinished: $unfinished);
        $id = $plan->record['id'];
        abort_unless($this->accessScope->canCreate($actor, $plan->record['program_id']), 403);

        return DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $actor, $plan, $unfinished, $notes) {
            Program::whereKey($plan->courseId)->lockForUpdate()->firstOrFail();
            $existing = CurriculumProposal::where('record_id', $id)->first();
            if ($existing) {
                abort_if($existing->removed_at !== null, 409, 'This curriculum was deleted. Start a new entry.');
                abort_unless($this->accessScope->canView($actor, $existing->record()), 403);
                return $id;
            }
            if (CurriculumPublication::where('record_id', $id)->exists()) {
                return $id;
            }
            $record = $plan->record;
            $record['version'] = null;
            $record['is_proposal'] = true;
            $record['proposal_owner_id'] = (string) $actor->getKey();
            $record['approval_status'] = ApprovalStatus::DRAFT;
            $record['edit_count'] = 1;
            $record['reviewed'] = ! $unfinished;
            $proposal = CurriculumProposal::create([
                'record_id' => $id, 'course_id' => $plan->courseId, 'major_id' => $plan->majorId,
                'open_series_id' => $id, 'source_record' => $record,
            ]);
            $this->changeLog->add($proposal, $actor, ChangeLog::CREATE, [
                'source' => ($record['source']['kind'] ?? 'pdf') === 'manual' ? 'manual' : 'pdf',
                'subjects' => count($record['subjects'] ?? []),
                ...($unfinished ? ['unfinished' => true] : []),
            ]);
            $this->semesterComments->sync($proposal, $actor, $notes);

            return $id;
        });
    }

    /** Checks that a proposal is complete enough to submit (outcomes, map, units, course codes). */
    public function validateSubmission(array $record): void
    {
        $this->curriculumMap->validate(
            $record['curriculum_map'] ?? [],
            $record['subjects'],
            $record['program_outcomes'] ?? [],
            $record['program_objectives'] ?? [],
            complete: true,
        );
        $this->programOutcomes->validate($record['program_outcomes'] ?? [], complete: true, objectives: $record['program_objectives'] ?? []);
        if (empty($record['reviewed'])) {
            throw ValidationException::withMessages(['approval' => 'Finish and review the saved draft before submitting it.']);
        }
        if (ApprovalStatus::of($record) === ApprovalStatus::RETURNED
            && ($record['edit_count'] ?? 0) <= ($record['returned_edit_count'] ?? 0)) {
            throw ValidationException::withMessages(['approval' => 'Save your corrections before submitting to OLOI again.']);
        }
        Validator::make($record, ['label' => ['required', 'string', 'max:180']])->validate();
        $this->courseIdentity->validate($record['subjects'], $record['subjects'], $record['id']);
        $this->checklistRows->validate($record['subjects'], ($record['source']['kind'] ?? '') === 'manual' ? null : $record['source']['pages'], true);
        $this->checklistUnits->validate($record['subjects'], calculate: true);
    }
}
