<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Validation\ValidationException;

class Filename
{
    /** Checks that the uploaded PDF's file name names the chosen program (and major). */
    public function validate(string $filename, array $program): void
    {
        $suffix = $program['major_name'] !== null ? ' major in '.$program['major_name'] : '';
        $expected = $program['base_program_name'].$suffix;
        $normalize = static fn (string $text): string => mb_strtolower(trim(preg_replace('/[\s_-]+/u', ' ', $text)));
        $actual = $normalize(pathinfo($filename, PATHINFO_FILENAME));
        foreach (array_unique([$program['base_program_name'], $program['source_base_program_name'] ?? $program['base_program_name']]) as $name) {
            $pattern = '/(?<![\pL\pN])'.preg_quote($normalize($name.$suffix), '/').'(?![\pL\pN])/u';
            if (preg_match($pattern, $actual)) {
                return;
            }
        }
        throw ValidationException::withMessages([
            'pdf' => 'The filename must include “'.$expected.'”. Example: '.preg_replace('/\s+/u', '_', $expected).'.pdf. '
                .'Capitalization, spaces, underscores and hyphens may differ.',
        ]);
    }
}
