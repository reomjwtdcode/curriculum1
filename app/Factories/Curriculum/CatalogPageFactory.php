<?php

namespace App\Factories\Curriculum;

use App\Data\Curriculum\CatalogPageQuery;
use App\Data\Curriculum\PageData;
use App\Services\Curriculum\Access\AccessScope;
use App\Services\Curriculum\Access\Roles;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Approval\SemesterComments;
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
    /** Subject lines per page on the Subjects tab. */
    private const SUBJECTS_PER_PAGE = 12;

    /** Curricula per page on the Curricula tab (same as Approval Status). */
    private const CURRICULA_PER_PAGE = 20;

    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly CatalogExplorer $explorer,
        private readonly CatalogComparison $comparison,
        private readonly AccessScope $access,
        private readonly CatalogQueryValidator $validator,
        private readonly ProgramOutcomes $programOutcomes,
        private readonly CurriculumMap $curriculumMap,
        private readonly SemesterComments $semesterComments,
    ) {
    }

    /** Prepares the catalog page: loads what the user may see, checks the filters, then builds the list, subjects, comparison or history. */
    public function make(array $input, bool $expectsJson): PageData
    {
        // The admins see every version by default (the Super Admin sets version numbers).
        if (auth()->user()?->hasAnyRole([Roles::OAD_ADMIN, Roles::SUPER_ADMIN])) {
            $input += ['scope' => 'all'];
        }
        // A department chair's catalog holds only their own programs, so the college and department filters are
        // hidden and ignored (an old link cannot apply a filter the chair can no longer see or reset).
        $ownDepartmentOnly = $this->access->seesOwnDepartmentOnly(auth()->user());
        if ($ownDepartmentOnly) {
            unset($input['college'], $input['department']);
        }
        // Every curriculum is prepared (the tab count, dropdowns and URL checks need them all). The URL checks read only
        // raw subject fields, so subject lines are prepared afterwards, and only for the curricula on screen.
        $catalog = $this->explorer->decorateCurricula($this->catalog->load());
        // Same canCompare() rule, with the assignment rows loaded once for the whole list.
        $canCompare = $this->access->compareChecker(auth()->user());
        $query = $this->validator->validate($input, $catalog, array_values(array_filter($catalog['curricula'], $canCompare)));
        if ($expectsJson && $query->errors) {
            throw ValidationException::withMessages($query->errors);
        }
        $catalog = $this->explorer->decorateSubjects($catalog, $this->curriculaOnScreen($query));
        $comparisonCurricula = array_values(array_filter($catalog['curricula'], $canCompare));
        $values = $this->viewData($query, $catalog, $comparisonCurricula);
        $values['ownDepartmentOnly'] = $ownDepartmentOnly;
        // Status filter and status cards offer only what this user sees (AccessScope, Dec 10, 2026).
        $values['visibleStatuses'] = $this->access->visibleStatuses(auth()->user());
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
        $matchingSubjects = $this->explorer->matchingSubjects($listingData['subjects'], $criteria);
        $filteredCurricula = $this->explorer->filterCurricula($listingData, $criteria, $matchingSubjects);
        // Only the Subjects tab shows the subject lines, so only it pays for sorting them.
        $listedSubjects = $query->tab === 'catalog' ? $this->explorer->sortSubjects($matchingSubjects) : $matchingSubjects;
        $this->keepPageInRange($query, $listedSubjects, $filteredCurricula);
        $subjects = $this->paginate($listedSubjects, self::SUBJECTS_PER_PAGE, $query);
        $curriculaPage = $this->paginate($filteredCurricula, self::CURRICULA_PER_PAGE, $query);
        $options = $this->explorer->filterOptions($data, $query->college, $query->program);
        $selectedCurriculum = collect($data['curricula'])->firstWhere('id', $query->curriculum);
        // The opened curriculum's lines, picked out once. With nothing open (or no history asked for), the helpers
        // get an empty list and return the same empty result without scanning every subject line.
        $selectedSubjects = $selectedCurriculum
            ? array_values(array_filter($data['subjects'], fn ($row) => $row['curriculum_id'] === $selectedCurriculum['id']))
            : [];
        $checklist = $this->explorer->groupChecklist($selectedSubjects, $query->curriculum);
        $historyData = $this->comparison->history($query->history !== '' ? $data['subjects'] : [], $query->history);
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
            // Every matching curriculum (the heading counts them all); curriculaPage holds the ones on this page.
            'filteredCurricula' => $filteredCurricula,
            'curriculaPage' => $curriculaPage,
            'supportsActiveScope' => $supportsActiveScope,
            'selectedCurriculum' => $selectedCurriculum,
            'programObjectives' => $this->programOutcomes->objectivesForDisplay($selectedCurriculum['program_objectives'] ?? []),
            'curriculumMap' => $this->curriculumMap->forDisplay(
                $selectedCurriculum['curriculum_map'] ?? [],
                $selectedSubjects,
                $selectedCurriculum['program_outcomes'] ?? [],
                $selectedCurriculum['program_objectives'] ?? [],
            ),
            'outcomeGroups' => $this->programOutcomes->forDisplay(
                $selectedCurriculum['program_outcomes'] ?? [],
                $selectedCurriculum['base_program_name'] ?? $selectedCurriculum['program_name'] ?? 'the selected program',
                $selectedCurriculum['program_objectives']['sections'] ?? null,
            ),
            // The Chair's semester comments, keyed "{year}-{semester}". Hidden once finally approved. They print only
            // in the NOTE rows of the Program of Study for CHED submission (ProgramOfStudyPdf reads them itself),
            // never on the Final Version or the OAD Checklist.
            'semesterComments' => $selectedCurriculum && ApprovalStatus::of($selectedCurriculum) !== ApprovalStatus::APPROVED
                ? $this->semesterComments->forRecord($selectedCurriculum['id']) : [],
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

    /**
     * The curricula whose subject lines this view shows: the opened curriculum, or the two being compared.
     * null = a list view, which needs every line (the Subjects tab, filters and history).
     *
     * @return list<string>|null
     */
    private function curriculaOnScreen(CatalogPageQuery $query): ?array
    {
        if ($query->tab === 'compare') {
            return array_values(array_filter([$query->left, $query->right]));
        }
        if ($query->tab === 'curricula' && $query->curriculum !== '') {
            return [$query->curriculum];
        }

        return null;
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

        // Only "latest version" depends on which curricula remain; everything else decorate() added still holds.
        return $this->explorer->markLatest($catalog);
    }

    /**
     * Keeps the page number on a real page of the list on screen, so the returned browser state and the pagination
     * agree: the Curricula tab counts curricula, the other tabs count subject lines. With a curriculum open, the list
     * is hidden and only that curriculum's lines were prepared, so the number is kept as it is: going back to the list
     * returns to the same page.
     */
    private function keepPageInRange(CatalogPageQuery $query, array $subjects, array $curricula): void
    {
        $query->page = max(1, $query->page);
        if ($query->tab === 'curricula' && $query->curriculum !== '') {
            return;
        }
        [$count, $perPage] = $query->tab === 'curricula'
            ? [count($curricula), self::CURRICULA_PER_PAGE]
            : [count($subjects), self::SUBJECTS_PER_PAGE];
        $query->page = min(max(1, (int) ceil($count / $perPage)), $query->page);
    }

    /** One page of a list, with links that keep the current filters (call keepPageInRange() first). */
    private function paginate(array $items, int $perPage, CatalogPageQuery $query): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            array_slice($items, ($query->page - 1) * $perPage, $perPage),
            count($items),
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
