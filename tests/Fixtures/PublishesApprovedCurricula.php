<?php

namespace Tests\Fixtures;

use App\Models\Cais\CurriculumProposal;
use App\Services\Curriculum\Import\ImportStore;
use App\Services\Curriculum\Publication\Publisher;
use Illuminate\Support\Str;

/** Creates an approved BSIT curriculum stored as a real publication (the shape OLOI approval produces). */
trait PublishesApprovedCurricula
{
    protected function bsitRow(array $changes = []): array
    {
        return [
            'code' => 'IT 1100', 'title' => 'Computing & Society', 'units' => '3',
            'lecture_units' => '3', 'laboratory_units' => '0', 'prerequisites' => '-',
            'year_level' => 1, 'semester' => 1, 'entry_type' => 'Checklist course',
            'elective_group' => '', 'source_page' => null, ...$changes,
        ];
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
