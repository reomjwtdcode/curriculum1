<?php

namespace App\Services\Curriculum\Reference;

use App\Models\Curriculum\RequestedProgram;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProgramMappings
{
    public function __construct(
        private readonly ProgramManifest $programManifest,
    ) {
    }

    private function local(): array
    {
        $disk = Storage::disk('local');
        if (! config('curriculum_publication.local_mappings') || ! app()->environment('local')
            || ! $disk->exists('imports/local-reference-mappings.json')) {
            return [];
        }
        $mapping = json_decode($disk->get('imports/local-reference-mappings.json'), true, 512, JSON_THROW_ON_ERROR);

        return ($mapping['scope'] ?? '') === 'local-only'
            && ($mapping['database'] ?? '') === DB::connection(config('curriculum.connection'))->getDatabaseName()
            ? $mapping : [];
    }

    /** The CAIS college ID mapped to a manifest college, if any. */
    public function college(string $key): ?int
    {
        $id = config('curriculum_publication.colleges', [])[$key] ?? ($this->local()['colleges'][$key] ?? null);

        return $id === null ? null : (int) $id;
    }

    /** The CAIS course_id/major_id mapped to a manifest program entry, if any. */
    public function program(array $entry): ?array
    {
        if (isset($entry['program_request_id'])) {
            $requestedProgram = RequestedProgram::approved()->find($entry['program_request_id']);
            if (! $requestedProgram || $requestedProgram->mapping_database !== DB::connection(config('curriculum.connection'))->getDatabaseName()) {
                return null;
            }

            $major = $entry['major_name'] === null ? null
                : $requestedProgram->majors()->whereKey($entry['program_major_id'] ?? '')->first();
            if ($entry['major_name'] !== null && (! $major || $major->entry_key !== $entry['id'])) {
                return null;
            }

            return ['course_id' => $requestedProgram->course_id, 'major_id' => $major?->major_id];
        }
        $mappings = array_replace($this->local()['programs'] ?? [], config('curriculum_publication.programs', []));
        if (isset($mappings[$entry['id']])) {
            return $mappings[$entry['id']];
        }
        // A no-major choice can reuse only a single, confirmed base-program mapping.
        if ($entry['major_name'] === null) {
            $siblings = collect($this->programManifest->reference()['programs'])
                ->where('base_program_id', $entry['base_program_id'])->whereNotNull('major_name');
            $ids = $siblings->map(fn ($sibling) => $mappings[$sibling['id']]['course_id'] ?? null);
            if ($ids->isNotEmpty() && ! $ids->contains(null) && $ids->unique()->count() === 1) {
                return ['course_id' => $ids->first(), 'major_id' => null];
            }
        }

        return null;
    }
}
