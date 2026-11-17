<?php

namespace App\Data\Curriculum;

/** Validated catalog filters. Loading, validation, and rendering live outside this DTO. */
class CatalogPageQuery
{
    public int $page = 1;

    public string $tab = 'curricula';

    public string $college = '';

    public string $department = '';

    public string $program = '';

    public string $effectiveYear = '';

    public string $scope = 'latest';

    public string $status = '';

    public string $sort = 'name_asc';

    public string $prefix = '';

    public string $code = '';

    public string $keyword = '';

    public bool $wholePhrase = false;

    public bool $similarSpellings = true;

    public string $curriculum = '';

    public string $history = '';

    public string $left = '';

    public string $right = '';

    public bool $differencesOnly = true;

    public array $errors = [];

    /** The checked filter values for the catalog view (without the errors and the page number). */
    public function values(): array
    {
        $values = get_object_vars($this);
        unset($values['errors'], $values['page']);

        return $values;
    }

    /** The filter values the page's JavaScript keeps in the URL (the tab is sent as `view`). */
    public function state(): array
    {
        $state = $this->values();
        unset($state['tab']);

        return ['view' => $this->tab, ...$state, 'page' => $this->page];
    }
}
