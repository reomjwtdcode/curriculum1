<?php

namespace App\Services\Curriculum\ChangeLog;

use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Support\Facades\Gate;

/** The change log of one curriculum's series, for the page and the PDF. Checks access first. */
class ChangeLogSheet
{
    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly ProgramManifest $manifest,
        private readonly ChangeLog $changeLog,
    ) {
    }

    /**
     * 404 when the record is unknown or removed, 403 when the user may not see its log (CurriculumPolicy::viewChangeLog).
     *
     * @return array{id: string, program: string, label: string, entries: \Illuminate\Support\Collection}
     */
    public function for(string $id): array
    {
        $row = $this->snapshots->find($id);
        Gate::authorize('viewChangeLog', $row);
        $record = $row->record();
        $program = collect($this->manifest->reference()['programs'])->firstWhere('id', $record['program_id'] ?? null);

        return [
            'id' => $row->record_id,
            'program' => $program['name'] ?? 'Program not mapped',
            'label' => $record['label'] ?? 'Curriculum',
            'entries' => $this->changeLog->forSeries($row->series_id ?? $row->record_id),
        ];
    }
}
