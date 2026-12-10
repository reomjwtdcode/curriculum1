<?php

namespace App\Services\Curriculum\ChangeLog;

use App\Services\Curriculum\Access\AccessScope;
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
        private readonly AccessScope $access,
    ) {
    }

    /**
     * 404 when the record is unknown or removed, 403 when the user may not see its log. $ability is the
     * CurriculumPolicy check: viewChangeLog for the page, downloadChangeLog for the PDF (not the OLOI Viewer).
     *
     * @return array{id: string, program: string, label: string, entries: \Illuminate\Support\Collection, canDownload: bool}
     */
    public function for(string $id, string $ability = 'viewChangeLog'): array
    {
        $row = $this->snapshots->find($id);
        Gate::authorize($ability, $row);
        $record = $row->record();
        $series = $row->series_id ?? $row->record_id;
        $program = collect($this->manifest->reference()['programs'])->firstWhere('id', $record['program_id'] ?? null);

        return [
            'id' => $row->record_id,
            'program' => $program['name'] ?? 'Program not mapped',
            'label' => $record['label'] ?? 'Curriculum',
            'entries' => $this->changeLog->forSeries($series, $this->hiddenVersions($series)),
            'canDownload' => Gate::allows('downloadChangeLog', $row),
        ];
    }

    /**
     * The series' current records (open proposals and versions not removed) the signed-in user may not open, for
     * example a newer draft revision for OLOI (AccessScope, Dec 10, 2026). Removed or deleted records keep their lines.
     *
     * @return list<string> record IDs
     */
    private function hiddenVersions(string $series): array
    {
        $canView = $this->access->viewChecker(auth()->user());

        return $this->snapshots->all(seriesIds: [$series])
            ->reject(fn ($row) => $canView($row->record()))
            ->pluck('record_id')->values()->all();
    }
}
