<?php

namespace App\Services\Curriculum\Revision;

use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use App\Services\Curriculum\ChangeLog\ChangeLog;
use App\Services\Curriculum\Validation\CurriculumId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RemovalService
{
    public function __construct(private readonly ChangeLog $changeLog)
    {
    }

    /** Hides the selected versions (or the whole series) from the catalog; rows stay in the database. */
    public function remove(string $id, string $scope = 'selected', ?array $selected = null): void
    {
        abort_unless(config('curriculum.temporary_removal_enabled'), 403);
        abort_unless(preg_match(CurriculumId::REGEX, $id), 404);
        $selected ??= [$id];
        Validator::make(['scope' => $scope, 'versions' => $selected], [
            'scope' => ['required', 'in:selected,all'], 'versions' => ['required', 'array', 'min:1', 'max:500'],
            'versions.*' => ['required', 'string', 'distinct', 'regex:'.CurriculumId::REGEX],
        ])->validate();

        DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $scope, $selected) {
            $publication = CurriculumPublication::query()->where('record_id', $id)->first()
                ?? CurriculumProposal::query()->whereNull('official_record_id')->where('record_id', $id)->firstOrFail();
            // Use the same program lock as revision saves to avoid a new version
            // appearing while its curriculum is being withdrawn.
            Program::query()->whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
            $series = $publication->series_id;
            $versions = CurriculumPublication::query()->where('course_id', $publication->course_id)
                ->where('series_id', $series)->lockForUpdate()->get()->toBase()
                ->concat(CurriculumProposal::query()->where('course_id', $publication->course_id)->whereNull('official_record_id')
                    ->where('series_id', $series)->lockForUpdate()->get());
            if ($scope === 'selected' && array_diff($selected, $versions->pluck('record_id')->all())) {
                throw ValidationException::withMessages(['versions' => 'Choose versions belonging to this curriculum only.']);
            }
            foreach ($versions as $version) {
                if ($scope === 'selected' && ! in_array($version->record_id, $selected, true)) {
                    continue;
                }
                // Removal only marks the row; the record content and retained PDF are kept.
                $newlyRemoved = $version->removed_at === null;
                $version->removed_at ??= now();
                $version->save();
                if ($newlyRemoved) {
                    $this->changeLog->add($version, auth()->user(), ChangeLog::REMOVE, ['scope' => $scope]);
                }
                if ($version instanceof CurriculumPublication) {
                    CurriculumVersion::query()->where('curriculum_id', $version->curriculum_id)->update(['status' => 0]);
                } else {
                    $version->open_series_id = null;
                    $version->save();
                }
            }
        });
    }
}
