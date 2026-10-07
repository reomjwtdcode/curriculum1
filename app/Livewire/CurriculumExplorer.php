<?php

namespace App\Livewire;

use App\Services\Curriculum\CatalogComparison;
use App\Services\Curriculum\BsitTestCatalog;
use App\Services\Curriculum\CatalogExplorer;
use App\Services\Curriculum\CatalogRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CurriculumExplorer extends Component
{
    use WithPagination;

    #[Url]
    public string $source = '';

    #[Url(as: 'view')]
    public string $tab = 'curricula';

    #[Url]
    public string $college = '';

    #[Url]
    public string $department = '';

    #[Url]
    public string $program = '';

    #[Url]
    public string $effectiveYear = '';

    #[Url]
    public string $scope = 'latest';

    #[Url]
    public string $prefix = '';

    #[Url]
    public string $code = '';

    #[Url]
    public string $keyword = '';

    #[Url]
    public bool $wholePhrase = false;

    #[Url]
    public bool $similarSpellings = true;

    #[Url]
    public string $curriculum = '';

    #[Url]
    public string $history = '';

    #[Url]
    public string $left = '';

    #[Url]
    public string $right = '';

    public bool $differencesOnly = true;

    public function mount(): void
    {
        $this->source = in_array($this->source, ['database', 'demo', 'bsit-test'], true) ? $this->source : config('curriculum.source');
        $this->tab = in_array($this->tab, ['curricula', 'catalog', 'compare'], true) ? $this->tab : 'curricula';
        $this->scope = in_array($this->scope, ['latest', 'all', 'active'], true) ? $this->scope : 'all';
        if (! request()->query->has('scope') && ($this->tab === 'catalog' || $this->source === 'database')) {
            $this->scope = $this->defaultScope();
        }
    }

    public function updated(string $property): void
    {
        if ($property === 'source') {
            $this->source = in_array($this->source, ['database', 'demo', 'bsit-test'], true) ? $this->source : 'database';
            $this->resetFilters();
            $this->reset('left', 'right', 'curriculum', 'history');
        } elseif ($property === 'college') {
            $this->reset('department', 'program', 'effectiveYear', 'curriculum', 'history');
        } elseif ($property === 'program') {
            $this->reset('effectiveYear', 'curriculum', 'history');
        } elseif ($property === 'wholePhrase' && $this->wholePhrase) {
            $this->similarSpellings = false;
        }
        if (! in_array($property, ['left', 'right', 'differencesOnly'], true)) {
            $this->resetPage();
        }
    }

    public function selectCollege(string $id): void
    {
        $this->college = $id;
        $this->updated('college');
    }

    public function switchTab(string $tab): void
    {
        if (! in_array($tab, ['curricula', 'catalog', 'compare'], true)) {
            return;
        }
        $this->tab = $tab;
        $this->scope = $this->defaultScope();
        $this->reset('curriculum', 'history', 'prefix', 'code', 'keyword');
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('college', 'department', 'program', 'effectiveYear', 'prefix', 'code', 'keyword', 'history', 'curriculum');
        $this->wholePhrase = false;
        $this->similarSpellings = true;
        $this->scope = $this->defaultScope();
        $this->resetPage();
    }

    public function openCurriculum(string $id): void
    {
        $this->curriculum = $id;
        $this->tab = 'curricula';
        $this->reset('prefix', 'code', 'keyword');
    }

    private function defaultScope(): string
    {
        return $this->tab === 'catalog' ? 'all' : ($this->source === 'database' ? 'active' : 'latest');
    }

    public function showHistory(string $identity): void
    {
        $this->history = $identity;
        $this->dispatch('history-opened');
    }

    public function compareCurriculum(string $id): void
    {
        $this->left = $id;
        $this->right = '';
        if ($this->source === 'bsit-test' && in_array($id, [BsitTestCatalog::BASELINE, BsitTestCatalog::REVISION], true)) {
            $this->right = $id === BsitTestCatalog::BASELINE ? BsitTestCatalog::REVISION : BsitTestCatalog::BASELINE;
        }
        $this->curriculum = '';
        $this->tab = 'compare';
    }

    public function render(CatalogRepository $repository, CatalogExplorer $explorer, CatalogComparison $comparator)
    {
        $data = $explorer->decorate($repository->load($this->source));
        $criteria = ['college' => $this->college, 'department' => $this->department, 'program' => $this->program, 'effectiveYear' => $this->effectiveYear, 'scope' => $this->scope, 'prefix' => $this->prefix, 'code' => mb_substr($this->code, 0, 100), 'keyword' => mb_substr($this->keyword, 0, 150), 'wholePhrase' => $this->wholePhrase, 'similarSpellings' => $this->similarSpellings];
        $filteredSubjects = $explorer->filterSubjects($data['subjects'], $criteria);
        $filteredCurricula = $explorer->filterCurricula($data, $criteria);
        $page = max(1, $this->getPage());
        $subjects = new LengthAwarePaginator(array_slice($filteredSubjects, ($page - 1) * 12, 12), count($filteredSubjects), 12, $page, ['path' => request()->url()]);
        $programOptions = array_values(array_filter($data['programs'], fn ($p) => $this->college === '' || $p['college_id'] === $this->college));
        $departmentOptions = array_values(array_filter($data['departments'], fn ($d) => $this->college === '' || $d['college_id'] === $this->college || collect($data['subjects'])->contains(fn ($s) => $s['college_id'] === $this->college && $s['department_id'] === $d['id'])));
        $yearOptions = collect($data['curricula'])->filter(fn ($c) => ($this->college === '' || $c['college_id'] === $this->college) && ($this->program === '' || $c['program_id'] === $this->program))->pluck('effective_year')->filter()->unique()->sortDesc()->values();
        $prefixOptions = collect($data['subjects'])->map(fn ($s) => CatalogExplorer::prefix($s['code']))->filter()->unique()->sort()->values();
        $selectedCurriculum = collect($data['curricula'])->firstWhere('id', $this->curriculum);
        $selectedSubjects = collect($data['subjects'])->where('curriculum_id', $this->curriculum);
        $electiveOptions = $selectedSubjects->filter(fn ($s) => ($s['entry_type'] ?? '') === 'Elective option')->groupBy('elective_group');
        $curriculumSubjects = $selectedSubjects->reject(fn ($s) => ($s['entry_type'] ?? '') === 'Elective option')->sortBy(fn ($s) => [((int) $s['year_level']), ((int) $s['semester']), $s['position'] ?? $s['code']])->groupBy(fn ($s) => 'Year '.($s['year_level'] ?? 'unassigned').' - Semester '.($s['semester'] ?? 'unassigned'));
        $historyData = $comparator->history($data['subjects'], $this->history);
        $leftCurriculum = collect($data['curricula'])->firstWhere('id', $this->left);
        $rightCurriculum = collect($data['curricula'])->firstWhere('id', $this->right);
        $comparison = $leftCurriculum && $rightCurriculum && $this->left !== $this->right
            ? $comparator->compare(array_values(array_filter($data['subjects'], fn ($s) => $s['curriculum_id'] === $this->left)), array_values(array_filter($data['subjects'], fn ($s) => $s['curriculum_id'] === $this->right)))
            : null;
        $fields = CatalogComparison::FIELDS;

        return view('livewire.curriculum-explorer', compact('data', 'subjects', 'filteredCurricula', 'programOptions', 'departmentOptions', 'yearOptions', 'prefixOptions', 'selectedCurriculum', 'curriculumSubjects', 'electiveOptions', 'historyData', 'comparison', 'leftCurriculum', 'rightCurriculum', 'fields'));
    }
}
