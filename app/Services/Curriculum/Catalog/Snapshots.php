<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Services\Curriculum\Approval\ApprovalStatus;
use Illuminate\Support\Collection;

class Snapshots
{
    /**
     * Visible publications plus open proposals. Optional filters run in SQL on the
     * Step 3 columns: approval status, manifest program keys, and CAIS course IDs.
     */
    public function all(?string $status = null, ?array $programKeys = null, ?array $courseIds = null, ?array $seriesIds = null): Collection
    {
        $filter = function ($query) use ($status, $programKeys, $courseIds, $seriesIds) {
            return $query
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->when($programKeys !== null, fn ($query) => $query->whereIn('program_key', $programKeys))
                ->when($courseIds !== null, fn ($query) => $query->whereIn('course_id', $courseIds))
                ->when($seriesIds !== null, fn ($query) => $query->whereIn('series_id', $seriesIds));
        };

        return $filter(CurriculumPublication::notRemoved())->get()->toBase()
            ->concat($filter(CurriculumProposal::open())->get());
    }

    /** Keep replaced drafts available for remarks history, but out of active lists. */
    public function active(Collection $publications): Collection
    {
        $superseded = $this->supersededDrafts($publications);

        return $publications->reject(fn ($publication) => isset($superseded[$publication->record_id]));
    }

    /** One visible proposal or publication by record ID (404 if removed or replaced). */
    public function find(string $id): CurriculumPublication|CurriculumProposal
    {
        $publication = CurriculumPublication::where('record_id', $id)->notRemoved()->first();
        if ($publication) {
            if ($publication->status !== ApprovalStatus::APPROVED) {
                $related = CurriculumPublication::where('course_id', $publication->course_id)->notRemoved()->get();
                abort_if(isset($this->supersededDrafts($related)[$id]), 404);
            }

            return $publication;
        }

        return CurriculumProposal::open()->where('record_id', $id)->firstOrFail();
    }

    /** Legacy unapproved publications are replaced by their approved descendants. */
    private function supersededDrafts(Collection $publications): array
    {
        $records = $publications->keyBy('record_id');
        $superseded = [];
        foreach ($publications as $publication) {
            $record = $publication->record();
            if (ApprovalStatus::of($record) !== ApprovalStatus::APPROVED) {
                continue;
            }
            $series = $record['series_id'] ?? null;
            $parentId = $record['revision_of'] ?? null;
            $visited = [];
            while ($parentId !== null && ! isset($visited[$parentId]) && $records->has($parentId)) {
                $visited[$parentId] = true;
                $parent = $records->get($parentId);
                $source = $parent->record();
                if ((int) $parent->course_id !== (int) $publication->course_id
                    || ($series !== null && ($source['series_id'] ?? $parent->record_id) !== $series)) {
                    break;
                }
                if (! ApprovalStatus::isOfficialVersion($source)) {
                    $superseded[$parentId] = true;
                }
                $parentId = $source['revision_of'] ?? null;
            }
        }

        return $superseded;
    }
}
