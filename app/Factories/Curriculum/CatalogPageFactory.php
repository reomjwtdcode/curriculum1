<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\CatalogPageQuery;
use App\Data\Curriculum\PageData;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Validation\CatalogQueryValidator;
use App\Services\Curriculum\Validation\CurriculumMap;
use App\Services\Curriculum\Validation\ProgramOutcomes;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class CatalogPageFactory
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly CatalogExplorer $explorer,
        private readonly CatalogComparison $comparison,
        private readonly AccessScope $access,
        private readonly CatalogQueryValidator $validator,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
    ) {
    }

    /** Prepares the catalog page: loads what the user may see, checks the filters, then builds the list, subjects, comparison or history. */
    public function make(array $input, bool $expectsJson): PageData
    {
        if (auth()->user()?->hasRole(\App\Services\Curriculum\Access\Roles::ADMIN)) {
            $input += ['scope' => 'all'];
        }
        $catalog = $this->explorer->decorate($this->catalog->load());
        // Same canCompare() rule, with the assignment rows loaded once for the whole list.
        $comparisonCurricula = array_values(array_filter($catalog['curricula'], $this->access->compareChecker(auth()->user())));
        $query = $this->validator->validate($input, $catalog, $comparisonCurricula);
        if ($expectsJson && $query->errors) {
            throw ValidationException::withMessages($query->errors);
        }
        $values = $this->viewData($query, $catalog, $comparisonCurricula);
        $errors = request()->hasSession() ? request()->session()->get('errors', new ViewErrorBag()) : new ViewErrorBag();
        $messages = new MessageBag($errors->getBag('default')->getMessages());
        $messages->merge($query->errors);
        $values['errors'] = (clone $errors)->put('default', $messages);

        return new PageData('curriculum.shared.catalog.index', $values, $query->state());
    }

    private function viewData(CatalogPageQuery $query, array $data, array $comparisonCurricula): array
    {
        $supportsActiveScope = collect($data['curricula'])->contains(fn ($item) => array_key_exists('is_active', $item));
        $criteria = [
            'college' => $query->college,
            'department' => $query->department,
            'departmentScope' => $query->tab === 'curricula' ? 'program' : 'subject',
            'program' => $query->program,
            'effectiveYear' => $query->effectiveYear,
            'scope' => $query->scope,
            'status' => $query->status,
            'sort' => $query->sort,
            'prefix' => $query->prefix,
            'code' => $query->code,
            'keyword' => $query->keyword,
            'wholePhrase' => $query->wholePhrase,
            'similarSpellings' => $query->similarSpellings,
        ];
        $listingData = $this->filterCatalogByStatus($data, $query->status);
        $filteredSubjects = $this->explorer->filterSubjects($listingData['subjects'], $criteria);
        $filteredCurricula = $this->explorer->filterCurricula($listingData, $criteria, $filteredSubjects);
        $subjects = $this->paginateSubjects($filteredSubjects, $query);
        $options = $this->explorer->filterOptions($data, $query->college, $query->program);
        $selectedCurriculum = collect($data['curricula'])->firstWhere('id', $query->curriculum);
        $checklist = $this->explorer->groupChecklist($data['subjects'], $query->curriculum);
        $historyData = $this->comparison->history($data['subjects'], $query->history);
        $leftCurriculum = collect($comparisonCurricula)->firstWhere('id', $query->left);
        $rightCurriculum = collect($comparisonCurricula)->firstWhere('id', $query->right);
        $comparison = null;
        if ($leftCurriculum && $rightCurriculum && $query->left !== $query->right) {
            $comparison = $this->compareCurricula($data['subjects'], $query->left, $query->right);
        }
        $comparisonRows = [];
        if ($comparison !== null) {
            $comparisonRows = array_values(array_filter(
                $comparison['rows'],
                fn ($row) => ! $query->differencesOnly || $row['state'] !== 'same',
            ));
        }
        $comparisonOptions = collect($comparisonCurricula)->groupBy('program_name');
        $catalogGroups = collect($subjects->items())->groupBy('department_name');
        $fields = CatalogComparison::FIELDS;

        return [
            ...$query->values(),
            'state' => $query->state(),
            ...$options,
            ...$checklist,
            'data' => $data,
            'subjects' => $subjects,
            'filteredCurricula' => $filteredCurricula,
            'supportsActiveScope' => $supportsActiveScope,
            'selectedCurriculum' => $selectedCurriculum,
            'programObjectives' => $this->programOutcomes->objectivesForDisplay($selectedCurriculum['program_objectives'] ?? []),
            'curriculumMap' => $this->curriculumMap->forDisplay(
                $selectedCurriculum['curriculum_map'] ?? [],
                array_values(array_filter($data['subjects'], fn ($row) => $row['curriculum_id'] === ($selectedCurriculum['id'] ?? null))),
                $selectedCurriculum['program_outcomes'] ?? [],
                $selectedCurriculum['program_objectives'] ?? [],
            ),
            'outcomeGroups' => $this->programOutcomes->forDisplay(
                $selectedCurriculum['program_outcomes'] ?? [],
                $selectedCurriculum['base_program_name'] ?? $selectedCurriculum['program_name'] ?? 'the selected program',
                $selectedCurriculum['program_objectives']['sections'] ?? null,
            ),
            'historyData' => $historyData,
            'comparison' => $comparison,
            'comparisonRows' => $comparisonRows,
            'comparisonOptions' => $comparisonOptions,
            'catalogGroups' => $catalogGroups,
            'leftCurriculum' => $leftCurriculum,
            'rightCurriculum' => $rightCurriculum,
            'fields' => $fields,
        ];
    }

    /** Filter before recomputing latest versions, so drafts cannot hide approved records. */
    private function filterCatalogByStatus(array $catalog, string $status): array
    {
        if ($status === '') {
            return $catalog;
        }

        $catalog['curricula'] = array_values(array_filter(
            $catalog['curricula'],
            fn ($record) => ApprovalStatus::of($record) === $status,
        ));
        $curriculumIds = array_column($catalog['curricula'], 'id');
        $catalog['subjects'] = array_values(array_filter(
            $catalog['subjects'],
            fn ($subject) => in_array($subject['curriculum_id'], $curriculumIds, true),
        ));

        return $this->explorer->decorate($catalog);
    }

    private function paginateSubjects(array $subjects, CatalogPageQuery $query): LengthAwarePaginator
    {
        $perPage = 12;
        $total = count($subjects);
        $lastPage = max(1, (int) ceil($total / $perPage));
        // Keep returned browser state and pagination on the same valid page.
        $query->page = min($lastPage, max(1, $query->page));

        return new LengthAwarePaginator(
            array_slice($subjects, ($query->page - 1) * $perPage, $perPage),
            $total,
            $perPage,
            $query->page,
            ['path' => url('/'), 'query' => $query->state()],
        );
    }

    private function compareCurricula(array $subjects, string $leftId, string $rightId): array
    {
        $leftSubjects = [];
        $rightSubjects = [];
        foreach ($subjects as $subject) {
            if ($subject['curriculum_id'] === $leftId) {
                $leftSubjects[] = $subject;
            }
            if ($subject['curriculum_id'] === $rightId) {
                $rightSubjects[] = $subject;
            }
        }

        return $this->comparison->compare($leftSubjects, $rightSubjects);
    }
}
