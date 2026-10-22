<?php

namespace App\Services\Curriculum\Approval;

use App\Models\User;
use App\Services\Curriculum\Catalog\CurriculumListService;
use App\Services\Curriculum\Catalog\CurriculumSnapshots;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CurriculumApprovalListService
{
    public function listing(User $user, array $input, string $defaultStatus): array
    {
        $criteria = Validator::make([
            'status' => array_key_exists('status', $input) ? ($input['status'] ?? '') : $defaultStatus,
            'sort' => $input['sort'] ?? 'edited_desc',
            'page' => $input['page'] ?? 1,
        ], [
            'status' => ['nullable', 'string', Rule::in(array_keys(CurriculumListService::STATUSES))],
            'sort' => ['required', 'string', Rule::in(array_keys(CurriculumListService::SORTS))],
            'page' => ['integer', 'between:1,1000000'],
        ])->validate();
        $criteria['status'] ??= '';
        $publications = app(CurriculumSnapshots::class)->all();
        if (! $user->hasPermissionTo('curricula.view-all')) {
            abort_unless($user->hasPermissionTo('curricula.view-assigned'), 403);
            $assigned = $user->curriculumPrograms()->pluck('program_key')->all();
            $publications = $publications->filter(fn ($item) => in_array($item->source_record['program_id'], $assigned, true));
        }
        $permittedRecords = $publications->mapWithKeys(fn ($publication) => [
            $publication->record_id => [...$publication->source_record, 'id' => $publication->record_id],
        ])->all();
        $programs = collect(app(ProgramManifest::class)->reference()['programs'])->keyBy('id');
        $rows = $publications->filter(fn ($publication) => $criteria['status'] === ''
            || ($publication->source_record['approval_status'] ?? 'draft') === $criteria['status'])
            ->map(function ($publication) use ($programs, $permittedRecords) {
                $record = $publication->source_record;
                $publication->setAttribute('review_remarks', app(CurriculumRemarks::class)->collect(
                    $permittedRecords[$publication->record_id],
                    $permittedRecords,
                ));

                return [
                    'id' => $publication->record_id,
                    'program_name' => $programs->get($record['program_id'] ?? '')['name'] ?? '',
                    'label' => $record['label'] ?? '', 'version' => $record['version'] ?? 1,
                    'created_at' => $record['created_at'] ?? $publication->created_at?->toIso8601String(),
                    'edited_at' => $record['edited_at'] ?? $record['created_at'] ?? $publication->created_at?->toIso8601String(),
                    'publication' => $publication,
                ];
            })->all();
        $rows = app(CurriculumListService::class)->sort($rows, $criteria['sort']);
        $page = min((int) $criteria['page'], max(1, (int) ceil(count($rows) / 20)));
        $publications = new LengthAwarePaginator(
            array_column(array_slice($rows, ($page - 1) * 20, 20), 'publication'),
            count($rows),
            20,
            $page,
            ['path' => request()->url(), 'query' => ['status' => $criteria['status'], 'sort' => $criteria['sort']]],
        );

        return ['publications' => $publications, 'status' => $criteria['status'], 'sort' => $criteria['sort']];
    }
}
