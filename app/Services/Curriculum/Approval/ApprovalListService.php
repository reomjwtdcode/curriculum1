<?php

namespace App\Services\Curriculum\Approval;

use App\Models\User;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Catalog\ListService;
use App\Services\Curriculum\Catalog\Snapshots;
use App\Services\Curriculum\Reference\ProgramManifest;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ApprovalListService
{
    public function __construct(
        private readonly Snapshots $snapshots,
        private readonly ProgramManifest $manifest,
        private readonly Remarks $remarks,
        private readonly ListService $lists,
        private readonly AccessScope $accessScope,
    ) {
    }

    /** The filtered, paginated list for OLOI's queue or the Chair's status page. */
    public function listing(User $user, array $input, string $defaultStatus): array
    {
        // Only the statuses this user sees can be asked for (OLOI never sees drafts: AccessScope, Dec 10, 2026).
        $visibleStatuses = $this->accessScope->visibleStatuses($user);
        $criteria = $this->validateFilters($input, $defaultStatus, $visibleStatuses);
        $status = $criteria['status'] === '' ? null : $criteria['status'];
        $assigned = null;
        if (! $user->can('curricula.view-all')) {
            abort_unless($user->can('curricula.view-assigned'), 403);
            // Same rule as the catalog (AccessScope), not the assignment snapshot rows.
            $assigned = $this->accessScope->programKeys($user);
        }
        // The database filters by status and assigned programs (WHERE status = ? AND program_key IN (...)).
        // Then the record rule (AccessScope::canView) drops what this user may not open, e.g. drafts for OLOI.
        $canView = $this->accessScope->viewChecker($user);
        $matches = $this->snapshots->all($status, $assigned)->filter(fn ($publication) => $canView($publication->record()));
        // Hiding replaced drafts and collecting older remarks need the other rows of the same
        // programs, so load those only for the programs that appear in the result.
        $related = $status === null ? $matches
            : $this->snapshots->all(null, $assigned, $matches->pluck('course_id')->unique()->values()->all())
                ->filter(fn ($publication) => $canView($publication->record()));
        $activeIds = $this->snapshots->active($related)->pluck('record_id')->flip();
        $permittedRecords = $related->mapWithKeys(fn ($publication) => [
            $publication->record_id => [...$publication->record(), 'id' => $publication->record_id],
        ])->all();
        $programs = collect($this->manifest->reference()['programs'])->keyBy('id');
        $rows = [];
        foreach ($matches as $publication) {
            if (! isset($activeIds[$publication->record_id])) {
                continue;
            }
            $record = $publication->record();

            // Remarks can include older versions, but only within the authorized records above.
            $publication->setAttribute('review_remarks', $this->remarks->collect(
                $permittedRecords[$publication->record_id],
                $permittedRecords,
            ));
            $createdAt = $record['created_at'] ?? $publication->created_at?->toIso8601String();
            $rows[] = [
                'id' => $publication->record_id,
                'program_name' => $programs->get($record['program_id'] ?? '')['name'] ?? '',
                'label' => $record['label'] ?? '',
                'version' => $record['version'] ?? 1,
                'created_at' => $createdAt,
                'edited_at' => $record['edited_at'] ?? $createdAt,
                'publication' => $publication,
            ];
        }
        $rows = $this->lists->sort($rows, $criteria['sort']);
        $page = min((int) $criteria['page'], max(1, (int) ceil(count($rows) / 20)));
        $publications = new LengthAwarePaginator(
            array_column(array_slice($rows, ($page - 1) * 20, 20), 'publication'),
            count($rows),
            20,
            $page,
            ['path' => request()->url(), 'query' => ['status' => $criteria['status'], 'sort' => $criteria['sort']]],
        );

        return [
            'publications' => $publications, 'status' => $criteria['status'], 'sort' => $criteria['sort'],
            'visibleStatuses' => $visibleStatuses,
        ];
    }

    /** @param list<string> $visibleStatuses the statuses the user may filter by (AccessScope::visibleStatuses) */
    private function validateFilters(array $input, string $defaultStatus, array $visibleStatuses): array
    {
        $criteria = Validator::make([
            'status' => array_key_exists('status', $input) ? ($input['status'] ?? '') : $defaultStatus,
            'sort' => $input['sort'] ?? 'edited_desc',
            'page' => $input['page'] ?? 1,
        ], [
            'status' => ['nullable', 'string', Rule::in($visibleStatuses)],
            'sort' => ['required', 'string', Rule::in(array_keys(ListService::SORTS))],
            'page' => ['integer', 'between:1,1000000'],
        ])->validate();
        $criteria['status'] ??= '';
        return $criteria;
    }
}
