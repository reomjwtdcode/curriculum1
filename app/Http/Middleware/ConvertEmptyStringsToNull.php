<?php

namespace App\Http\Middleware;

class ConvertEmptyStringsToNull extends \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull
{
    protected function transform($key, $value)
    {
        // Checklist text deliberately distinguishes an empty cell from null and a dash.
        if (str_starts_with($key, 'rows.')) {
            return $value;
        }

        return parent::transform($key, $value);
    }
}
