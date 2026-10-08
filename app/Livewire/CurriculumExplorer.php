<?php

namespace App\Livewire;

use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CurriculumExplorer extends Component {
    use WithPagination;

    #[Url(as: 'view')]
    public mixed $tab = 'curricula';

    #[Url]
    public mixed $college = '';

    #[Url]
    public mixed $department = '';

    #[Url]
    public mixed $program = '';

    #[Url]
    public mixed $effectiveYear = '';

    #[Url]
    public mixed $scope = 'latest';

    #[Url]
    public mixed $prefix = '';

    #[Url]
    public mixed $code = '';

    #[Url]
    public mixed $keyword = '';

    #[Url]
    public mixed $wholePhrase = false;

    #[Url]
    public mixed $similarSpellings = true;

    #[Url]
    public mixed $curriculum = '';

    #[Url]
    public mixed $history = '';

    #[Url]
    public mixed $left = '';

    #[Url]
    public mixed $right = '';

    public mixed $differencesOnly = true;

    private ?array $catalogCache = null;

    private array $previousValues = [];

    private function catalog(): array {
        return $this->catalogCache ??= app(CatalogExplorer::class)->decorate(app(CatalogRepository::class)->load());
    }

    protected function rules(): array {
        $catalog = $this->catalog();
        $options = app(CatalogExplorer::class)->filterOptions($catalog, $this->college, $this->program);
        $curriculumIds = array_column($catalog['curricula'], 'id');
        $historyIds = array_map([CatalogComparison::class, 'identity'], $catalog['subjects']);

        return [
            'tab' => ['required', 'string', Rule::in(['curricula', 'catalog', 'compare'])],
            'scope' => ['required', 'string', Rule::in(['latest', 'all', 'active'])],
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
            'left' => ['string', Rule::in(['', ...$curriculumIds])],
            'right' => ['string', Rule::in(['', ...$curriculumIds])],
            'history' => ['string', Rule::in(['', ...$historyIds])],
        ];
    }

    public function mount(): void {
        $booleanFields = ['wholePhrase', 'similarSpellings', 'differencesOnly'];
        foreach (array_keys($this->rules()) as $property) {
            $queryName = $property === 'tab' ? 'view' : $property;
            // Livewire decodes JSON-like URL strings; retain literal search text and IDs.
            if (request()->query->has($queryName) && $property !== 'differencesOnly') {
                $this->$property = request()->query($queryName);
                if (in_array($property, $booleanFields, true)) {
                    $this->$property = match ($this->$property) {
                        'true', '1' => true,
                        'false', '0' => false,
                        default => $this->$property,
                    };
                }
            }
            $validator = Validator::make([$property => $this->$property], [$property => $this->rules()[$property]]);
            if ($validator->fails()) {
                $this->reset($property);
                $this->addError($property, $validator->errors()->first($property));
            }
        }
        if (! request()->query->has('scope') && $this->tab === 'catalog') {
            $this->scope = $this->defaultScope();
        }
        $this->normalizeSearchOptions();
    }

    public function updating(string $property, mixed $value): void {
        abort_unless($property === 'paginators.page' || array_key_exists($property, $this->rules()), 422, 'This filter is not supported.');
        $this->previousValues[$property] = data_get($this, $property);
    }

    private function validateInput(string $property, mixed $value, bool $required = false): void {
        $rules = $this->rules();
        abort_unless(array_key_exists($property, $rules), 422, 'This filter is not supported.');
        if ($required) {
            array_unshift($rules[$property], 'required');
        }
        Validator::make([$property => $value], [$property => $rules[$property]])->validate();
        $this->resetValidation($property);
    }

    private function normalizeSearchOptions(): void {
        if ($this->wholePhrase) {
            $this->similarSpellings = false;
        }
        // An old URL can still carry a scope unsupported by the current imported catalog.
        if ($this->scope === 'active' && ! $this->supportsActiveScope()) {
            $this->scope = $this->defaultScope();
        }
    }

    private function supportsActiveScope(): bool {
        return collect($this->catalog()['curricula'])->contains(fn ($item) => array_key_exists('is_active', $item));
    }

    public function updated(string $property): void {
        try {
            if ($property === 'paginators.page') {
                Validator::make(['page' => $this->getPage()], ['page' => ['required', 'integer', 'min:1']])->validate();
                $this->resetValidation('page');
                return;
            }
            $this->validateInput($property, $this->$property);
        } catch (ValidationException $exception) {
            // Livewire handles hook exceptions; restore state before it renders the error.
            data_set($this, $property, $this->previousValues[$property]);
            throw $exception;
        }

        if ($property === 'college') {
            $this->reset('department', 'program', 'effectiveYear', 'curriculum', 'history');
        } elseif ($property === 'program') {
            $this->reset('effectiveYear', 'curriculum', 'history');
        }
        $this->normalizeSearchOptions();
        if (! in_array($property, ['left', 'right', 'differencesOnly'], true)) {
            $this->resetPage();
        }
    }

    public function selectCollege(mixed $id): void {
        $this->validateInput('college', $id);
        $this->college = $id;
        $this->updated('college');
    }

    public function switchTab(mixed $tab): void {
        $this->validateInput('tab', $tab, true);
        $this->tab = $tab;
        $this->scope = $this->defaultScope();
        $this->reset('curriculum', 'history', 'prefix', 'code', 'keyword');
        $this->resetPage();
    }

    public function resetFilters(): void {
        $this->resetValidation();
        $this->reset('college', 'department', 'program', 'effectiveYear', 'prefix', 'code', 'keyword', 'history', 'curriculum');
        $this->wholePhrase = false;
        $this->similarSpellings = true;
        $this->scope = $this->defaultScope();
        $this->resetPage();
    }

    public function openCurriculum(mixed $id): void {
        $this->validateInput('curriculum', $id, true);
        $this->curriculum = $id;
        $this->tab = 'curricula';
        $this->reset('prefix', 'code', 'keyword');
    }

    private function defaultScope(): string {
        return $this->tab === 'catalog' ? 'all' : 'latest';
    }

    public function showHistory(mixed $identity): void {
        $this->validateInput('history', $identity, true);
        $this->history = $identity;
        $this->dispatch('history-opened');
    }

    public function compareCurriculum(mixed $id): void {
        $this->validateInput('left', $id, true);
        $this->left = $id;
        $this->right = '';
        if (in_array($id, [CatalogRepository::BASELINE, CatalogRepository::REVISION], true)) {
            $this->right = $id === CatalogRepository::BASELINE ? CatalogRepository::REVISION : CatalogRepository::BASELINE;
        }
        $this->curriculum = '';
        $this->tab = 'compare';
    }

    public function render(CatalogExplorer $explorer, CatalogComparison $comparator) {
        $data = $this->catalog();
        $supportsActiveScope = $this->supportsActiveScope();
        $criteria = [
            'college' => $this->college,
            'department' => $this->department,
            'program' => $this->program,
            'effectiveYear' => $this->effectiveYear,
            'scope' => $this->scope,
            'prefix' => $this->prefix,
            'code' => $this->code,
            'keyword' => $this->keyword,
            'wholePhrase' => $this->wholePhrase,
            'similarSpellings' => $this->similarSpellings,
        ];
        $filteredSubjects = $explorer->filterSubjects($data['subjects'], $criteria);
        $filteredCurricula = $explorer->filterCurricula($data, $criteria, $filteredSubjects);
        $lastPage = max(1, (int) ceil(count($filteredSubjects) / 12));
        $page = min($lastPage, max(1, (int) $this->getPage()));
        $subjects = new LengthAwarePaginator(
            array_slice($filteredSubjects, ($page - 1) * 12, 12),
            count($filteredSubjects),
            12,
            $page,
            ['path' => request()->url()],
        );
        $options = $explorer->filterOptions($data, $this->college, $this->program);
        $selectedCurriculum = collect($data['curricula'])->firstWhere('id', $this->curriculum);
        $checklist = $explorer->groupChecklist($data['subjects'], $this->curriculum);
        $historyData = $comparator->history($data['subjects'], $this->history);
        $leftCurriculum = collect($data['curricula'])->firstWhere('id', $this->left);
        $rightCurriculum = collect($data['curricula'])->firstWhere('id', $this->right);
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
        $comparisonOptions = collect($data['curricula'])->groupBy('program_name');
        $catalogGroups = collect($subjects->items())->groupBy('department_name');
        $fields = CatalogComparison::FIELDS;

        return view('livewire.curriculum-explorer', [
            ...$options,
            ...$checklist,
            ...compact(
                'data', 'subjects', 'filteredCurricula', 'supportsActiveScope',
                'selectedCurriculum', 'historyData', 'comparison', 'comparisonRows',
                'comparisonOptions', 'catalogGroups', 'leftCurriculum', 'rightCurriculum', 'fields',
            ),
        ]);
    }
}
