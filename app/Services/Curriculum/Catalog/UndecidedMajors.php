<?php

namespace App\Services\Curriculum\Catalog;

use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\Major;
use App\Models\Cais\UndecidedMajor;
use App\Models\User;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Validation\ValidationException;

/**
 * The "Students without a major" setting: per program, the major whose curriculum students follow until they choose
 * one (EffectiveCurricula step 3). Programs whose curricula cover two or more majors are offered, and so is any
 * program with a saved choice (so a choice that still decides what students get can always be seen and cleared).
 */
class UndecidedMajors
{
    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly ProgramManifest $manifest,
        private readonly EffectiveCurricula $curricula,
    ) {
    }

    /**
     * Each program whose live curricula (publications not removed, open proposals) cover two or more majors, plus
     * each program with a saved choice. A saved major with no live curriculum stays in the list, marked so.
     *
     * @return list<array{course_id: int, program: string, majors: array<int, string>, chosen: ?int, gets: ?string}>
     */
    public function programs(): array
    {
        $entries = collect($this->manifest->reference()['programs'])->keyBy('id');
        $chosen = UndecidedMajor::pluck('major_id', 'course_id')->map(fn ($majorId) => (int) $majorId)->all();
        $records = $this->snapshots->active($this->snapshots->all())
            ->filter(fn ($record) => $record->course_id !== null && $record->major_id !== null)
            ->groupBy(fn ($record) => (int) $record->course_id);
        $courseIds = $records->filter(fn ($group) => $group->pluck('major_id')->unique()->count() >= 2)->keys()
            ->merge(array_keys($chosen))->map(fn ($courseId) => (int) $courseId)->unique();
        $programs = [];
        foreach ($courseIds as $courseId) {
            $group = $records->get($courseId, collect());
            $majors = $group->mapWithKeys(fn ($record) => [
                (int) $record->major_id => $entries->get($record->program_key)['major_name'] ?? 'Major '.$record->major_id,
            ])->all();
            $saved = $chosen[$courseId] ?? null;
            if ($saved !== null && ! isset($majors[$saved])) {
                $majors[$saved] = ($entries->get($this->programKey($courseId, $saved) ?? '')['major_name'] ?? 'Major '.$saved)
                    .' (no curriculum now)';
            }
            asort($majors);
            $entry = $entries->get($group->first()?->program_key ?? $this->programKey($courseId, $saved) ?? '');
            $programs[] = [
                'course_id' => $courseId,
                'program' => $entry['base_program_name'] ?? $entry['name'] ?? 'Program '.$courseId,
                'majors' => $majors,
                'chosen' => $saved,
                'gets' => $this->describe($this->curricula->forStudent($courseId, null), $entries->all()),
            ];
        }
        usort($programs, fn ($a, $b) => strcmp($a['program'], $b['program']));

        return $programs;
    }

    /** Saves (or, with no major, clears) the major undecided students of this program follow. */
    public function set(User $actor, int $courseId, ?int $majorId): void
    {
        $program = collect($this->programs())->firstWhere('course_id', $courseId);
        if ($program === null) {
            throw ValidationException::withMessages(['major_id' => 'This program has no curricula for more than one major.']);
        }
        if ($majorId === null) {
            UndecidedMajor::where('course_id', $courseId)->delete();

            return;
        }
        if (! isset($program['majors'][$majorId]) || Major::query()->whereKey($majorId)->where('course_id', $courseId)->doesntExist()) {
            throw ValidationException::withMessages(['major_id' => "Choose one of this program's majors."]);
        }
        UndecidedMajor::updateOrCreate(['course_id' => $courseId], ['major_id' => $majorId, 'set_by' => (string) $actor->getKey()]);
    }

    /** The module program key mapped to this CAIS program and major (config curriculum_publication.programs). */
    private function programKey(int $courseId, ?int $majorId): ?string
    {
        $key = collect(config('curriculum_publication.programs'))->search(fn ($ids) => (int) ($ids['course_id'] ?? 0) === $courseId
            && (int) ($ids['major_id'] ?? 0) === (int) $majorId);

        return $key === false ? null : (string) $key;
    }

    /** "Zoology, Version 1" for the curriculum undecided students get, or null when there is none. */
    private function describe(?int $curriculumId, array $entries): ?string
    {
        if ($curriculumId === null) {
            return null;
        }
        $publication = CurriculumPublication::where('curriculum_id', $curriculumId)->first();
        if ($publication === null) {
            return 'CAIS curriculum '.$curriculumId;
        }
        $major = $entries[$publication->program_key]['major_name'] ?? 'No major';

        return $major.', Version '.$publication->version;
    }
}
