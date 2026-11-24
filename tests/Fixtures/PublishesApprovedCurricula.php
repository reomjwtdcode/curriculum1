<?php

namespace Tests\Fixtures;

use App\Models\Cais\CurriculumProposal;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Publication\Publisher;
use App\Services\Curriculum\Validation\CourseIdentity;
use Illuminate\Support\Str;

/** Creates an approved BSIT curriculum stored as a real publication (the shape OLOI approval produces). */
trait PublishesApprovedCurricula
{
    /**
     * Saves one real checklist change through the editor (a comment alone is not a correction).
     * Needs $this->withCredentials() first. @return string the record ID that holds the change
     */
    protected function saveCorrection(string $id, string $title): string
    {
        $page = $this->get('/curricula/create')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $record = $this->savedRecord($id);
        $rows = app(CourseIdentity::class)->editorRows($id, $record['subjects']);
        $rows[0]['title'] = $title;

        return $this->postJson('/curricula/'.$id.'/revisions', [
            'draftToken' => $page->viewData('draftToken'), 'title' => 'BSIT 2024', 'effectiveYear' => '',
            'rows' => $rows, 'expectedRevision' => $record['edit_count'] ?? 0, 'reviewed' => true,
        ])->assertOk()->json('data.id');
    }

    protected function bsitRow(array $changes = []): array
    {
        return [
            'code' => 'IT 1100', 'title' => 'Computing & Society', 'units' => '3',
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null, ...$changes,
        ];
    }

    /** A saved BSIT draft proposal with the program outcomes a submission needs. @return string its record ID */
    protected function submittableDraft(array $rows): string
    {
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology', 'title' => 'BSIT 2024',
        ], $rows);
        $peo = '11111111-1111-4111-8111-111111111111';
        $outcomes = [];
        foreach (['all_programs', 'ite_disciplines', 'program_specific'] as $group) {
            $outcomes[$group] = [['code' => 'a', 'description' => 'Outcome.', 'statement' => 'Outcome statement.', 'peo_ids' => [$peo]]];
        }
        $this->changeSavedRecord($id, ['program_outcomes' => $outcomes, 'program_objectives' => [
            'introduction' => '', 'outcome_introduction' => '', 'items' => [['id' => $peo, 'description' => 'Professional competence.']],
        ]]);

        return $id;
    }

    /** @return string the published record ID */
    protected function publishApproved(array $rows, array $changes = []): string
    {
        $id = app(ImportStore::class)->saveManual((string) Str::uuid(), 'owner', [
            'program' => 'bachelor-of-science-in-information-technology',
            'title' => 'OAD checklist test', 'effectiveYear' => '', 'sourceReference' => '',
        ], $rows);
        $record = [...$this->savedRecord($id), 'approval_status' => 'approved', 'is_proposal' => false, 'version' => 1, ...$changes];
        CurriculumProposal::where('record_id', $id)->delete();
        config(['curriculum_publication.enabled' => true]);
        app(Publisher::class)->publish($record);

        return $id;
    }
}
