<?php

namespace App\Services\Curriculum\Revision;

use App\Data\Curriculum\VersionChange;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class VersionService
{
    public function set(string $id, VersionChange $change): void
    {
        abort_unless(preg_match('/\A(?:manual|import)-[a-f0-9]{64}\z/', $id), 404);
        if (! config('curriculum_publication.catalog')) {
            Cache::lock('curriculum-save:'.$id, 30)->block(5, function () use ($id, $change) {
                $disk = Storage::disk('local');
                $path = 'curriculum-imports/records/'.$id.'.json';
                abort_unless($disk->exists($path), 404);
                $record = json_decode($disk->get($path), true, 512, JSON_THROW_ON_ERROR);
                abort_unless(($record['id'] ?? null) === $id && empty($record['removed_at']), 404);
                $updated = $this->change($record, $change);
                if ($updated !== $record) {
                    File::replace($disk->path($path), json_encode($updated, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
                }
            });

            return;
        }

        DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $change) {
            $publication = CurriculumPublication::where('record_id', $id)->whereNull('removed_at')->firstOrFail();
            Program::whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            $publication = CurriculumPublication::whereKey($publication->getKey())->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            $record = $publication->source_record;
            $updated = $this->change($record, $change);
            if ($updated === $record) {
                return;
            }
            $series = $record['series_id'] ?? $id;
            if (CurriculumProposal::open()->where('open_series_id', $series)->exists()) {
                throw ValidationException::withMessages(['version' => 'This curriculum has an open proposal. Complete its review or delete the proposal before changing version numbers.']);
            }
            $duplicate = CurriculumPublication::where('course_id', $publication->course_id)->whereNull('removed_at')->where('record_id', '!=', $id)
                ->get()->contains(function ($other) use ($series, $change) {
                    $source = $other->source_record;

                    return ($source['series_id'] ?? $source['id']) === $series && (int) ($source['version'] ?? 0) === $change->version;
                });
            if ($duplicate) {
                throw ValidationException::withMessages(['version' => 'That version number belongs to another visible version of this curriculum. Choose another number.']);
            }
            $mapping = CurriculumVersion::where('curriculum_id', $publication->curriculum_id)
                ->where('course_id', $publication->course_id)->lockForUpdate()->firstOrFail();
            $mapping->version_number = $change->version;
            $mapping->save();
            $publication->source_record = $updated;
            // record_hash identifies the original published source for idempotent import retries.
            $publication->save();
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
