<?php

namespace App\Services\Curriculum\Revision;

use App\Services\Curriculum\Import\ManualDraftIdentity;
use App\Services\Curriculum\Publication\CurriculumPublisher;
use App\Services\Curriculum\Import\CurriculumImportStore;
use App\Data\Curriculum\ChecklistSubmission;
use App\Models\Cais\CurriculumPublication;
use App\Models\Cais\Program;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CurriculumRevisionService
{
    public function find(string $id): CurriculumPublication
    {
        abort_unless(config('curriculum_publication.catalog'), 404);

        return CurriculumPublication::query()->where('record_id', $id)->whereNull('removed_at')->firstOrFail();
    }

    public function save(string $parentId, ChecklistSubmission $submission): string
    {
        try {
            return $this->persist($parentId, $submission);
        } catch (ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new \App\Exceptions\CurriculumOperationFailed('rows', 'The new version could not be saved. Your edits are still here; try again.', 'Curriculum revision failed.', $exception);
        }
    }

    private function persist(string $parentId, ChecklistSubmission $submission): string
    {
        $token = app(ManualDraftIdentity::class)->resolve($submission->draftToken, $submission->owner);
        $parent = $this->find($parentId);
        $id = explode('-', $parentId)[0].'-'.hash('sha256', $parentId.'|'.$submission->owner.'|'.$token);

        return DB::connection(config('curriculum.connection'))->transaction(function () use ($parent, $parentId, $submission, $id) {
            Program::query()->whereKey($parent->course_id)->lockForUpdate()->firstOrFail();
            $existing = CurriculumPublication::query()->where('record_id', $id)->first();
            if ($existing) {
                if ($existing->removed_at !== null) {
                    throw ValidationException::withMessages(['rows' => 'This saved version was removed. Open the latest version.']);
                }

                return $id;
            }
            $parent = CurriculumPublication::where('record_id', $parentId)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
            if (request()->route()) {
                \Illuminate\Support\Facades\Gate::authorize('edit-curriculum', [$parent->source_record]);
            }
            $original = $parent->source_record;
            $record = $original;
            unset($record['approval_history'], $record['approval_remarks']);
            $record['approval_status'] = auth()->user()?->hasPermissionTo('curricula.revise-approved') ? 'submitted' : 'draft';
            $record['id'] = $id;
            $record['series_id'] = $original['series_id'] ?? $parentId;
            $record['revision_of'] = $parentId;
            $record['version'] = (int) $original['version'] + 1;
            $record['created_at'] = now()->toIso8601String();
            $record['label'] = $submission->metadata['title'];
            $record['effective_year'] = $submission->metadata['effectiveYear'] ?: null;
            $record['subjects'] = app(CurriculumImportStore::class)->validateRows(
                $submission->rows,
                ($original['source']['kind'] ?? '') === 'manual' ? null : $original['source']['pages'],
                true,
            );
            foreach ($record['subjects'] as &$row) {
                $total = 0;
                $numeric = false;
                foreach (['lecture_units', 'laboratory_units'] as $field) {
                    $value = trim($row[$field] ?? '');
                    if (in_array($value, ['', '-', '<>'], true)) {
                        continue;
                    }
                    if (! is_numeric($value) || (float) $value < 0) {
                        throw ValidationException::withMessages(['rows' => 'Lecture and laboratory units must be non-negative numbers, blank, a dash, or <>.']);
                    }
                    $total += (float) $value;
                    $numeric = true;
                }
                if ($numeric) {
                    $row['units'] = (string) $total;
                }
            }
            unset($row);
            $record['subjects'] = app(CurriculumImportStore::class)->validateRows($record['subjects'], ($original['source']['kind'] ?? '') === 'manual' ? null : $original['source']['pages'], true);
            // Browser row identifiers are bookkeeping, not academic changes.
            $content = static function (array $rows): array {
                $positions = [];
                foreach ($rows as $index => $row) {
                    if (isset($row['row_key'])) {
                        $positions[$row['row_key']] = $index;
                    }
                }

                return array_map(static fn ($row) => [
                    ...array_intersect_key($row, array_flip(CurriculumImportStore::FIELDS)),
                    'prerequisite_subjects' => array_map(static fn ($key) => $positions[$key], $row['prerequisite_subjects'] ?? []),
                    'prerequisite_text' => array_key_exists('prerequisite_text', $row) ? $row['prerequisite_text'] : $row['prerequisites'],
                ], $rows);
            };
            if ($record['label'] === $original['label'] && $record['effective_year'] === $original['effective_year']
                && $content($record['subjects']) == $content($original['subjects'])) {
                throw ValidationException::withMessages(['rows' => 'No changes to save. Edit the curriculum before creating a new version.']);
            }
            app(CurriculumPublisher::class)->checkRevision($record, (int) $parent->course_id);
            unset($record['removed_at'], $record['draft_token']);
            $disk = Storage::disk('local');
            $path = 'curriculum-imports/records/'.$id.'.json';
            $disk->makeDirectory('curriculum-imports/records');
            File::replace($disk->path($path), json_encode($record, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            app(CurriculumPublisher::class)->publish($id);

            return $id;
        });
    }
}
