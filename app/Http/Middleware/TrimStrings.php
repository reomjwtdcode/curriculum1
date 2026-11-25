<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    protected function transform($key, $value)
    {
        if (str_starts_with($key, 'rows.')) {
            return $value;
        }

        return parent::transform($key, $value);
    }

    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
        // The Super Admin's temporary password for someone else (Add user, Reset password, MD/32).
        'temporary_password',
    ];
}
