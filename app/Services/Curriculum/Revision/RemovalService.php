<?php

namespace App\Services\Curriculum\Revision;

use App\Exceptions\CurriculumOperationFailed;
use App\Models\Cais\CurriculumProposal;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\CurriculumVersion;
use App\Models\Cais\Program;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class RemovalService
{
    public function remove(string $id, string $scope = 'selected', ?array $selected = null): void
    {
        abort_unless(config('curriculum.temporary_removal_enabled'), 403);
        abort_unless(preg_match('/\A(?:manual|import)-[a-f0-9]{64}\z/', $id), 404);
        $selected ??= [$id];
        Validator::make(['scope' => $scope, 'versions' => $selected], [
            'scope' => ['required', 'in:selected,all'], 'versions' => ['required', 'array', 'min:1', 'max:500'],
            'versions.*' => ['required', 'string', 'distinct', 'regex:/\A(?:manual|import)-[a-f0-9]{64}\z/'],
        ])->validate();

        if (config('curriculum_publication.catalog')) {
            DB::connection(config('curriculum.connection'))->transaction(function () use ($id, $scope, $selected) {
                $publication = CurriculumPublication::query()->where('record_id', $id)->first()
                    ?? CurriculumProposal::query()->whereNull('official_record_id')->where('record_id', $id)->firstOrFail();
                // Use the same program lock as revision saves to avoid a new version
                // appearing while its curriculum is being withdrawn.
                Program::query()->whereKey($publication->course_id)->lockForUpdate()->firstOrFail();
                $source = $publication->source_record;
                $series = $source['series_id'] ?? $source['id'];
                $versions = CurriculumPublication::query()->where('course_id', $publication->course_id)->lockForUpdate()->get()->toBase()
                    ->concat(CurriculumProposal::query()->where('course_id', $publication->course_id)->whereNull('official_record_id')->lockForUpdate()->get())
                    ->filter(function ($version) use ($series) {
                        $record = $version->source_record;

                        return ($record['series_id'] ?? $record['id']) === $series;
                    });
                if ($scope === 'selected' && array_diff($selected, $versions->pluck('record_id')->all())) {
                    throw ValidationException::withMessages(['versions' => 'Choose versions belonging to this curriculum only.']);
                }
                foreach ($versions as $version) {
                    if ($scope === 'selected' && ! in_array($version->record_id, $selected, true)) {
                        continue;
                    }
                    $version->removed_at ??= now();
                    $version->save();
                    if ($version instanceof CurriculumPublication) {
                        CurriculumVersion::query()->where('curriculum_id', $version->curriculum_id)->update(['status' => 0]);
                    } else {
                        $version->open_series_id = null;
                        $version->save();
                    }
                }
            });

            return;
        }

        abort_if($scope === 'selected' && $selected !== [$id], 422, 'Only this version is available in file storage.');
        try {
            Cache::lock('curriculum-save:'.$id, 30)->block(5, function () use ($id) {
                $disk = Storage::disk('local');
                $path = 'curriculum-imports/records/'.$id.'.json';
                abort_unless($disk->exists($path), 404);
                $record = json_decode($disk->get($path), true, 512, JSON_THROW_ON_ERROR);
                if (($record['id'] ?? null) !== $id) {
                    throw new \UnexpectedValueException('Curriculum record identity mismatch.');
                }
                if (!empty($record['removed_at'])) {
                    return;
                }
                // Retain the original record and PDF; retries of old saves must not resurrect it.
                $record['removed_at'] = now()->toIso8601String();
                File::replace($disk->path($path), json_encode($record, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            });
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new CurriculumOperationFailed(
                'curriculum',
                'The curriculum could not be removed. Please try again.',
                'Curriculum removal failed.',
                $exception,
            );
        }
    }
}
