<?php

namespace App\Services\Curriculum;

use App\Exceptions\CurriculumOperationFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CurriculumRemovalService
{
    public function remove(string $id): void
    {
        abort_unless(config('curriculum.temporary_removal_enabled'), 403);
        abort_unless(preg_match('/\A(?:manual|import)-[a-f0-9]{64}\z/', $id), 404);

        if (config('curriculum_publication.catalog')) {
            \Illuminate\Support\Facades\DB::connection(config('curriculum.connection'))->transaction(function () use ($id) {
                $publication = \App\Models\Cais\CurriculumPublication::query()->where('record_id', $id)->lockForUpdate()->firstOrFail();
                $publication->removed_at ??= now();
                $publication->save();
                \App\Models\Cais\CurriculumVersion::query()->where('curriculum_id', $publication->curriculum_id)->update(['status' => 0]);
            });

            return;
        }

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
