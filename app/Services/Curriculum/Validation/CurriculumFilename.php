<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Validation\ValidationException;

class CurriculumFilename
{
    public function validate(string $filename, array $program): void
    {
        $expected = $program['base_program_name'];
        if ($program['major_name'] !== null) {
            $expected .= ' major in '.$program['major_name'];
        }
        $normalize = static fn (string $text): string => mb_strtolower(trim(preg_replace('/[\s_-]+/u', ' ', $text)));
        $actual = $normalize(pathinfo($filename, PATHINFO_FILENAME));
        $pattern = '/(?<![\pL\pN])'.preg_quote($normalize($expected), '/').'(?![\pL\pN])/u';
        if (! preg_match($pattern, $actual)) {
            throw ValidationException::withMessages([
                'pdf' => 'The filename must include “'.$expected.'”. Example: '.preg_replace('/\s+/u', '_', $expected).'.pdf. Capitalization, spaces, underscores and hyphens may differ.',
            ]);
        }
    }
}
