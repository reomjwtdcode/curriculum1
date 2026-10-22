<?php

namespace App\Data\Curriculum;

use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogRepository;
use App\Services\Curriculum\Access\CurriculumAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CatalogPageQuery
{
    public int $page = 1;

    public mixed $tab = 'curricula';

    public mixed $college = '';

    public mixed $department = '';

    public mixed $program = '';

    public mixed $effectiveYear = '';

    public mixed $scope = 'latest';

    public mixed $status = '';

    public mixed $sort = 'name_asc';

    public mixed $prefix = '';

    public mixed $code = '';

    public mixed $keyword = '';

    public mixed $wholePhrase = false;

    public mixed $similarSpellings = true;

    public mixed $curriculum = '';

    public mixed $history = '';

    public mixed $left = '';

    public mixed $right = '';

    public mixed $differencesOnly = true;

    private ?array $catalogCache = null;

    private ?array $comparisonCache = null;

    private function comparisonCurricula(): array
    {
        return $this->comparisonCache ??= array_values(array_filter(
            $this->catalog()['curricula'],
            fn ($record) => app(CurriculumAccess::class)->canCompare(auth()->user(), $record),
        ));
    }


    private function catalog(): array
    {
        return $this->catalogCache ??= app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
    }

    protected function rules(): array
    {
        $catalog = $this->catalog();
        $options = app(CatalogExplorer::class)->filterOptions($catalog, $this->college, $this->program);
        $curriculumIds = array_column($catalog['curricula'], 'id');
        $comparisonIds = array_column($this->comparisonCurricula(), 'id');
        $historyIds = array_map([CatalogComparison::class, 'identity'], $catalog['subjects']);

        return [
            'tab' => ['required', 'string', Rule::in(['curricula', 'catalog', 'compare'])],
            'scope' => ['required', 'string', Rule::in(['latest', 'all', 'active'])],
            'status' => ['string', Rule::in(['', ...array_keys(\App\Services\Curriculum\Catalog\CurriculumListService::STATUSES)])],
            'sort' => ['required', 'string', Rule::in(array_keys(\App\Services\Curriculum\Catalog\CurriculumListService::SORTS))],
            'college' => ['string', Rule::in(['', ...array_column($catalog['colleges'], 'id')])],
            'program' => ['string', Rule::in(['', ...array_column($options['programOptions'], 'id')])],
            'department' => ['string', Rule::in(['', ...array_column($options['departmentOptions'], 'id')])],
            'effectiveYear' => ['string', Rule::in(['', ...$options['yearOptions']->all()])],
            'prefix' => ['string', Rule::in(['', ...$options['prefixOptions']->all()])],
            'code' => ['string', 'max:100'],
            'keyword' => ['string', 'max:150'],
            'wholePhrase' => ['boolean'],
            'similarSpellings' => ['boolean'],
            'differencesOnly' => ['boolean'],
            'curriculum' => ['string', Rule::in(['', ...$curriculumIds])],
            'left' => ['string', Rule::in(['', ...$comparisonIds])],
            'right' => ['string', Rule::in(['', ...$comparisonIds])],
            'history' => ['string', Rule::in(['', ...$historyIds])],
        ];
    }

    public function __construct(array $input = [])
    {
        $defaults = get_class_vars(self::class);
        $input['tab'] = $input['view'] ?? 'curricula';
        if (! array_key_exists('scope', $input) && $input['tab'] === 'catalog') {
            $input['scope'] = 'all';
        }
        foreach (array_keys($this->rules()) as $property) {
            if (array_key_exists($property, $input)) {
                $value = $input[$property];
                if (in_array($property, ['wholePhrase', 'similarSpellings', 'differencesOnly'], true)) {
                    $value = match ($value) {
                        'true', '1', 1 => true,
                        'false', '0', 0 => false,
                        default => $value,
                    };
                }
                $validator = Validator::make([$property => $value], [$property => $this->rules()[$property]]);
                if ($validator->fails()) {
                    $this->errors[$property] = $validator->errors()->get($property);
                    $this->$property = $defaults[$property];
                } else {
                    $this->$property = $value;
                }
            }
        }
        $validator = Validator::make(['page' => $input['page'] ?? 1], ['page' => ['integer', 'min:1', 'max:1000000']]);
        if ($validator->fails()) {
            $this->errors['page'] = $validator->errors()->get('page');
        } else {
            $this->page = (int) ($input['page'] ?? 1);
        }
        $this->normalizeSearchOptions();
    }

    public array $errors = [];

    public function state(): array
    {
        $state = [];
        foreach (array_keys($this->rules()) as $property) {
            $state[$property === 'tab' ? 'view' : $property] = $this->$property;
        }
        $state['page'] = $this->page;
        return $state;
    }

    private function normalizeSearchOptions(): void
    {
        if ($this->wholePhrase) {
            $this->similarSpellings = false;
        }
        // An old URL can still carry a scope unsupported by the current imported catalog.
        if ($this->scope === 'active' && ! $this->supportsActiveScope()) {
            $this->scope = $this->defaultScope();
        }
    }

    private function supportsActiveScope(): bool
    {
        return collect($this->catalog()['curricula'])->contains(fn ($item) => array_key_exists('is_active', $item));
    }

    private function defaultScope(): string
    {
        return $this->tab === 'catalog' ? 'all' : 'latest';
    }

    public function viewData(CatalogExplorer $explorer, CatalogComparison $comparator): array
    {
        $data = $this->catalog();
        $supportsActiveScope = $this->supportsActiveScope();
        $criteria = [
            'college' => $this->college,
            'department' => $this->department,
            'program' => $this->program,
            'effectiveYear' => $this->effectiveYear,
            'scope' => $this->scope,
            'status' => $this->status,
            'sort' => $this->sort,
            'prefix' => $this->prefix,
            'code' => $this->code,
            'keyword' => $this->keyword,
            'wholePhrase' => $this->wholePhrase,
            'similarSpellings' => $this->similarSpellings,
        ];
        $listingData = $data;
        if ($this->status !== '') {
            $listingData['curricula'] = array_values(array_filter($data['curricula'], fn ($record) => ($record['approval_status'] ?? 'draft') === $this->status));
            $ids = array_column($listingData['curricula'], 'id');
            $listingData['subjects'] = array_values(array_filter($data['subjects'], fn ($subject) => in_array($subject['curriculum_id'], $ids, true)));
            $listingData = $explorer->decorate($listingData);
        }
        $filteredSubjects = $explorer->filterSubjects($listingData['subjects'], $criteria);
        $filteredCurricula = $explorer->filterCurricula($listingData, $criteria, $filteredSubjects);
        $lastPage = max(1, (int) ceil(count($filteredSubjects) / 12));
        $page = min($lastPage, max(1, (int) $this->page));
        $this->page = $page;
        $subjects = new LengthAwarePaginator(
            array_slice($filteredSubjects, ($page - 1) * 12, 12),
            count($filteredSubjects),
            12,
            $page,
            ['path' => url('/'), 'query' => $this->state()],
        );
        $options = $explorer->filterOptions($data, $this->college, $this->program);
        $selectedCurriculum = collect($data['curricula'])->firstWhere('id', $this->curriculum);
        $checklist = $explorer->groupChecklist($data['subjects'], $this->curriculum);
        $historyData = $comparator->history($data['subjects'], $this->history);
        $leftCurriculum = collect($this->comparisonCurricula())->firstWhere('id', $this->left);
        $rightCurriculum = collect($this->comparisonCurricula())->firstWhere('id', $this->right);
        $comparison = $leftCurriculum && $rightCurriculum && $this->left !== $this->right
            ? $comparator->compare(
                array_values(array_filter($data['subjects'], fn ($subject) => $subject['curriculum_id'] === $this->left)),
                array_values(array_filter($data['subjects'], fn ($subject) => $subject['curriculum_id'] === $this->right)),
            )
            : null;
        $comparisonRows = [];
        if ($comparison !== null) {
            $comparisonRows = array_values(array_filter(
                $comparison['rows'],
                fn ($row) => ! $this->differencesOnly || $row['state'] !== 'same',
            ));
        }
        $comparisonOptions = collect($this->comparisonCurricula())->groupBy('program_name');
        $catalogGroups = collect($subjects->items())->groupBy('department_name');
        $fields = CatalogComparison::FIELDS;

        return [
            ...array_combine(array_keys($this->rules()), array_map(fn ($key) => $this->$key, array_keys($this->rules()))),
            'state' => $this->state(),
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
