<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Validation\Rule;

/**
 * The school years a curriculum's effective year can be: 2024-2025 up to at least 2035-2036, and always two
 * school years past the current year. Blank means not confirmed. Used by the entry forms' dropdown and every save.
 */
class EffectiveYear
{
    private const FIRST_START_YEAR = 2024;
    private const MINIMUM_LAST_START_YEAR = 2035;

    /** @return list<string> e.g. ['2024-2025', '2025-2026', …], oldest first. */
    public function options(): array
    {
        $last = max(self::MINIMUM_LAST_START_YEAR, now()->year + 2);

        return array_map(fn (int $year) => $year.'-'.($year + 1), range(self::FIRST_START_YEAR, $last));
    }

    /** Blank, or one of the listed school years. */
    public function rules(): array
    {
        return ['nullable', 'string', Rule::in($this->options())];
    }
}
