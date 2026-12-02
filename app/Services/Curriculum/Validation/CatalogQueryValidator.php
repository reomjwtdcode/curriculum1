<?php

namespace App\Services\Curriculum\Validation;

use App\Data\Curriculum\CatalogPageQuery;
use App\Services\Curriculum\Approval\ApprovalStatus;
use App\Services\Curriculum\Catalog\CatalogComparison;
use App\Services\Curriculum\Catalog\CatalogExplorer;
use App\Services\Curriculum\Catalog\ListService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Invalid URL filters fall back individually so the HTML page remains usable. */
class CatalogQueryValidator
{
    public function __construct(private readonly CatalogExplorer $explorer)
    {
    }

    /** Checks the catalog URL filters against what exists and returns them as a CatalogPageQuery. */
    public function validate(array $input, array $catalog, array $comparisonCurricula): CatalogPageQuery
    {
        $query = new CatalogPageQuery();
        $input['tab'] = $input['view'] ?? 'curricula';
        if (! array_key_exists('scope', $input) && $input['tab'] === 'catalog') {
            $input['scope'] = 'all';
        }

        // Validate parents first: program choices depend on college, other choices on program.
        $rules = $this->rules($catalog, $comparisonCurricula, $query);
        foreach (array_keys($rules) as $property) {
            if (! array_key_exists($property, $input)) {
                continue;
            }
            $value = $input[$property];
            if (in_array($property, ['wholePhrase', 'similarSpellings', 'differencesOnly'], true)) {
                $value = match ($value) {
                    'true', '1', 1 => true,
                    'false', '0', 0 => false,
                    default => $value,
                };
            }
            $validator = Validator::make([$property => $value], [$property => $rules[$property]]);
            if ($validator->fails()) {
                $query->errors[$property] = $validator->errors()->get($property);
                continue;
            }
            $query->$property = $value;
            if (in_array($property, ['college', 'program'], true)) {
                $rules = $this->rules($catalog, $comparisonCurricula, $query);
            }
        }

        $validator = Validator::make(['page' => $input['page'] ?? 1], ['page' => ['integer', 'min:1', 'max:1000000']]);
        if ($validator->fails()) {
            $query->errors['page'] = $validator->errors()->get('page');
        } else {
            $query->page = (int) ($input['page'] ?? 1);
        }
        if ($query->wholePhrase) {
            $query->similarSpellings = false;
        }
        if ($query->scope === 'active' && ! collect($catalog['curricula'])->contains(fn ($item) => array_key_exists('is_active', $item))) {
            $query->scope = $query->tab === 'catalog' ? 'all' : 'latest';
        }

        return $query;
    }

    private function rules(array $catalog, array $comparisonCurricula, CatalogPageQuery $query): array
    {
        $options = $this->explorer->filterOptions($catalog, $query->college, $query->program);
        $curriculumIds = array_column($catalog['curricula'], 'id');
        $comparisonIds = array_column($comparisonCurricula, 'id');
        $historyIds = array_map([CatalogComparison::class, 'identity'], $catalog['subjects']);

        return [
            'tab' => ['required', 'string', Rule::in(['curricula', 'catalog', 'compare'])],
            'scope' => ['required', 'string', Rule::in(['latest', 'all', 'active', 'proposals'])],
            'status' => ['string', Rule::in(['', ...array_keys(ApprovalStatus::LABELS)])],
            'sort' => ['required', 'string', Rule::in(array_keys(ListService::SORTS))],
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
}
