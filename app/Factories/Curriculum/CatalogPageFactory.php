<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\CatalogPageQuery;
use App\Data\Curriculum\CurriculumPageData;
use App\Services\Curriculum\Access\CurriculumAccess;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Validation\CatalogQueryValidator;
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
        private readonly CurriculumAccess $access,
        private readonly CatalogQueryValidator $validator,
    ) {
    }

    public function make(array $input, bool $expectsJson): CurriculumPageData
    {
        $catalog = $this->explorer->decorate($this->catalog->load());
        $comparisonCurricula = array_values(array_filter(
            $catalog['curricula'],
            fn ($record) => $this->access->canCompare(auth()->user(), $record),
        ));
        $query = $this->validator->validate($input, $catalog, $comparisonCurricula);
        if ($expectsJson && $query->errors) {
            throw ValidationException::withMessages($query->errors);
        }
        $values = $this->viewData($query, $catalog, $comparisonCurricula);
        $errors = request()->hasSession() ? request()->session()->get('errors', new ViewErrorBag()) : new ViewErrorBag();
        $messages = new MessageBag($errors->getBag('default')->getMessages());
        $messages->merge($query->errors);
        $values['errors'] = (clone $errors)->put('default', $messages);

        return new CurriculumPageData('curriculum.catalog.index', $values, $query->state());
    }

    private function viewData(CatalogPageQuery $query, array $data, array $comparisonCurricula): array
    {
        $explorer = $this->explorer;
        $comparator = $this->comparison;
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
        $listingData = $data;
        if ($query->status !== '') {
            $listingData['curricula'] = array_values(array_filter($data['curricula'], fn ($record) => ($record['approval_status'] ?? 'draft') === $query->status));
            $ids = array_column($listingData['curricula'], 'id');
            $listingData['subjects'] = array_values(array_filter($data['subjects'], fn ($subject) => in_array($subject['curriculum_id'], $ids, true)));
            $listingData = $explorer->decorate($listingData);
        }
        $filteredSubjects = $explorer->filterSubjects($listingData['subjects'], $criteria);
        $filteredCurricula = $explorer->filterCurricula($listingData, $criteria, $filteredSubjects);
        $lastPage = max(1, (int) ceil(count($filteredSubjects) / 12));
        $page = min($lastPage, max(1, (int) $query->page));
        $query->page = $page;
        $subjects = new LengthAwarePaginator(
            array_slice($filteredSubjects, ($page - 1) * 12, 12),
            count($filteredSubjects),
            12,
            $page,
            ['path' => url('/'), 'query' => $query->state()],
        );
        $options = $explorer->filterOptions($data, $query->college, $query->program);
        $selectedCurriculum = collect($data['curricula'])->firstWhere('id', $query->curriculum);
        $checklist = $explorer->groupChecklist($data['subjects'], $query->curriculum);
        $historyData = $comparator->history($data['subjects'], $query->history);
        $leftCurriculum = collect($comparisonCurricula)->firstWhere('id', $query->left);
        $rightCurriculum = collect($comparisonCurricula)->firstWhere('id', $query->right);
        $comparison = $leftCurriculum && $rightCurriculum && $query->left !== $query->right
            ? $comparator->compare(
                array_values(array_filter($data['subjects'], fn ($subject) => $subject['curriculum_id'] === $query->left)),
                array_values(array_filter($data['subjects'], fn ($subject) => $subject['curriculum_id'] === $query->right)),
            )
            : null;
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
            ...compact(
                'data',
                'subjects',
                'filteredCurricula',
                'supportsActiveScope',
                'selectedCurriculum',
                'historyData',
                'comparison',
                'comparisonRows',
                'comparisonOptions',
                'catalogGroups',
                'leftCurriculum',
                'rightCurriculum',
                'fields',
            ),
        ];
    }
}
