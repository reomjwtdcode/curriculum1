<?php

namespace App\Services\Curriculum\Revision;

use App\Data\Curriculum\VersionChange;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VersionService
{
    public function __construct(private readonly ChangeLog $changeLog)
    {
    }

    /** Admin sets an approved curriculum's version number (refuses numbers used by another visible version). */
    public function set(string $id, VersionChange $change): void
    {
        abort_unless(preg_match(CurriculumId::REGEX, $id), 404);
        DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $change) {
            $publication = CurriculumPublication::where('record_id', $id)->notRemoved()->firstOrFail();
            Program::whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            $publication = CurriculumPublication::whereKey($publication->getKey())->notRemoved()->lockForUpdate()->firstOrFail();
            $record = $publication->record();
            $updated = $this->change($record, $change);
            if ($updated === $record) {
                return;
            }
            $series = $record['series_id'] ?? $id;
            if (CurriculumProposal::open()->where('open_series_id', $series)->exists()) {
                throw ValidationException::withMessages([
                    'version' => 'This curriculum has an open proposal. Complete its review or delete the proposal before changing version numbers.',
                ]);
            }
            $duplicate = CurriculumPublication::where('course_id', $publication->course_id)->notRemoved()->where('record_id', '!=', $id)
                ->where('series_id', $series)->where('version', $change->version)->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'version' => 'That version number belongs to another visible version of this curriculum. Choose another number.',
                ]);
            }
            $mapping = CurriculumVersion::where('curriculum_id', $publication->curriculum_id)
                ->where('course_id', $publication->course_id)->lockForUpdate()->firstOrFail();
            $mapping->version_number = $change->version;
            $mapping->save();
            $publication->source_record = $updated;
            // record_hash identifies the original published source for idempotent import retries.
            $publication->save();
            $this->changeLog->add($publication, $change->actorId, ChangeLog::SET_VERSION, [
                'from' => (int) $record['version'], 'to' => $change->version,
            ]);
        }, 3);
    }

    private function change(array $record, VersionChange $change): array
    {
        if (($record['is_proposal'] ?? false) || ! isset($record['version'])) {
            throw ValidationException::withMessages(['version' => 'Proposals receive their first official version on approval.']);
        }
        if ((int) $record['version'] !== $change->expectedVersion) {
            throw ValidationException::withMessages(['version' => 'The version changed in another window. Reload the curriculum before trying again.']);
        }
        if ((int) $record['version'] === $change->version) {
            return $record;
        }
        $record['version_history'][] = [
            'from' => (int) $record['version'], 'to' => $change->version,
            'actor_id' => $change->actorId, 'at' => now()->toIso8601String(),
        ];
        $record['version'] = $change->version;

        return $record;
    }
}
