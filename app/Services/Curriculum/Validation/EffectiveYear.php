<?php

namespace App\Services\Curriculum\Validation;

use Closure;

/**
 * A curriculum's effective year: two four-digit years typed in two boxes, saved as "2024-2025". Any years are
 * allowed as long as the second is later than the first (2024-2026 is fine; 2024-2024 and 2027-2026 are not)
 * (Dec 7, 2026). Blank means not confirmed. Used by every save; public/js/entry/effective-year.js has the same rule.
 */
class EffectiveYear
{
    public const FORMAT_MESSAGE = 'Enter both years as four digits, e.g. 2024 and 2025.';

    public const ORDER_MESSAGE = 'The second year must be later than the first, e.g. 2024 and 2025.';

    /** Blank, or a school year such as 2024-2025. */
    public function rules(): array
    {
        return ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{4})$/D', $value, $years)) {
                $fail(self::FORMAT_MESSAGE);
            } elseif ((int) $years[2] <= (int) $years[1]) {
                $fail(self::ORDER_MESSAGE);
            }
        }];
    }
}
