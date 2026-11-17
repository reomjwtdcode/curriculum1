<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\OadDetail;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Approval\Remarks;
use App\Services\Curriculum\Approval\ReviewManagement;

/** Turns the saved curriculum records the user may see into catalog curricula and subject lines. */
class SavedCurricula
{
    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly AccessScope $access,
        private readonly Remarks $remarks,
    ) {
    }

    /**
     * Adds the saved curricula this user may see (and their subject lines) to the catalog.
     *
     * @param list<string>|null $seriesIds only these series (null = all)
     */
    public function addTo(array $catalog, ?array $seriesIds = null): array
    {
        $publications = $this->snapshots->all(seriesIds: $seriesIds);
        $activeRecordIds = $this->snapshots->active($publications)->keyBy('record_id')->all();
        $oadDetails = $this->oadDetails();
        $records = $publications->map(fn ($publication) => $publication->record())->all();
        // Same canView() rule, with the user's assignment rows loaded once for the whole list.
        $canView = request()->route() ? $this->access->viewChecker(auth()->user()) : null;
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
                'approval_status' => ApprovalStatus::of($record),
                'return_reason' => ApprovalStatus::of($record) === ApprovalStatus::RETURNED ? ($record['return_reason'] ?? null) : null,
                'created_at' => $record['created_at'] ?? null,
                'edited_at' => $record['edited_at'] ?? $record['created_at'] ?? null,
                'approval_remarks' => $record['approval_remarks'] ?? null,
                'approval_feedback' => $this->remarks->collect($record, $permittedRecords),
                'newer_version_id' => (int) ($latest['version'] ?? 1) > (int) ($record['version'] ?? 1) ? $latest['id'] : null,
                'newer_version_number' => $latest['version'] ?? 1,
                'newer_version_status' => ApprovalStatus::of($latest),
                'base_program_id' => $record['base_program_id'] ?? $program['base_program_id'] ?? $record['program_id'],
                'base_program_name' => $baseProgramName, 'major_name' => $majorName,
                'effective_year' => $record['effective_year'], 'version' => $record['version'],
                'review_token' => ReviewManagement::token($record),
                'label' => $record['label'].' ('.$versionLabel.')', 'imported' => true,
                'source_kind' => $manual ? 'manual' : 'pdf',
                'source_name' => $manual ? ($record['source']['reference'] ?: 'Manual entry') : $record['source']['filename'],
                'source_note' => $manual ? 'Manually entered Program of Study checklist. No source PDF is attached.'
                    : 'Uploaded Program of Study, PDF pages '.implode(', ', $record['source']['pages']).'.',
                'metadata_note' => $proposal ? 'Draft proposal. Final approval (by OLOI and CHED) creates the official version; saving progress does not consume a version number.'
                    : 'Version '.$record['version'].' for this curriculum. Approval does not automatically activate a curriculum.',
                'review_notes' => $record['review_notes'],
                'printed_semester_totals' => $record['semester_totals'],
                'program_outcomes' => $record['program_outcomes'] ?? [],
                'program_objectives' => $record['program_objectives'] ?? [],
                'curriculum_map' => $record['curriculum_map'] ?? [],
                'oad_details' => OadDetail::forDisplay($oadDetails->get($record['id'])),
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
            $catalog['message'] = 'Draft proposals can be saved and reviewed before submission. '
                .'Only final approval (by OLOI and CHED) creates an official version; activation is separate.';
        }

        return $catalog;
    }

    /**
     * OAD details keyed by record ID. Empty when the table has not been migrated yet, so the catalog
     * keeps working (every approved record then shows "OAD details pending").
     */
    private function oadDetails(): \Illuminate\Support\Collection
    {
        try {
            return OadDetail::query()->get()->keyBy('record_id');
        } catch (\Illuminate\Database\QueryException $exception) {
            \Illuminate\Support\Facades\Log::warning('OAD details are unavailable; run the curriculum_oad_details migration.', [
                'operation' => 'load_oad_details', 'exception' => get_class($exception),
            ]);

            return collect();
        }
    }
}
