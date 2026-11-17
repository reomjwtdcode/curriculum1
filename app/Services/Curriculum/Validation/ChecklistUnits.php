<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Validation\ValidationException;

class ChecklistUnits
{
    /** Checks lecture/lab units (whole numbers) and, if asked, fills in each row's total units. */
    public function validate(array $rows, bool $calculate = false, bool $unfinished = false): array
    {
        $errors = [];
        foreach ($rows as $index => &$row) {
            $total = 0;
            $hasComponent = false;
            foreach (['lecture_units', 'laboratory_units', 'units'] as $field) {
                $value = $row[$field] ?? null;
                if ($value === null || $value === '') {
                    $errors["rows.$index.$field"] = 'Units are required. Enter 0 explicitly if there are no units.';
                    continue;
                }
                // Digit strings are the browser/source representation of whole numbers.
                if ((! is_int($value) && ! is_string($value))
                    || ! preg_match('/^[0-9]{1,2}$/D', (string) $value) || (int) $value > 12) {
                    $errors["rows.$index.$field"] = 'Use whole numbers from 0 to 12, with at most two digits. '
                        .'Letters, decimals, signs, and special characters are not allowed.';
                    continue;
                }
                if ($field !== 'units') {
                    $hasComponent = true;
                    $total += (int) $value;
                }
            }
            if ($total > 12) {
                $errors["rows.$index.units"] = 'Lecture and laboratory units must have a combined total of 12 or less.';
            }
            if ($calculate && ! $unfinished) {
                if (! $hasComponent) {
                    $errors["rows.$index.units"] = 'Enter lecture or laboratory units as a whole number from 0 to 12.';
                }
                $row['units'] = (string) $total;
            }
        }
        unset($row);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }
}
