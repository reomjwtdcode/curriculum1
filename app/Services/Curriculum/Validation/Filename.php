<?php

namespace App\Services\Curriculum\Validation;

use Illuminate\Validation\ValidationException;

class Filename
{
    /**
     * Checks that the uploaded PDF's file name names the chosen program (and major).
     * When No major / track is chosen, $majors (the program's major entries) refuses a file named for one of them,
     * such as "…_major_in_BIOMATHEMATICS.pdf", so a major's checklist is not saved without its major.
     */
    public function validate(string $filename, array $program, array $majors = []): void
    {
        $actual = $this->normalize(pathinfo($filename, PATHINFO_FILENAME));
        if (! $this->names($actual, $program)) {
            $suffix = $program['major_name'] !== null ? ' major in '.$program['major_name'] : '';
            $expected = $program['base_program_name'].$suffix;
            throw ValidationException::withMessages([
                'pdf' => 'The filename must include “'.$expected.'”. Example: '.preg_replace('/\s+/u', '_', $expected).'.pdf. '
                    .'Capitalization, spaces, underscores and hyphens may differ.',
            ]);
        }
        if ($program['major_name'] !== null) {
            return;
        }
        foreach ($majors as $major) {
            if ($this->names($actual, $major)) {
                throw ValidationException::withMessages([
                    'pdf' => 'The filename names the “'.$major['major_name'].'” major, but No major / track was chosen. '
                        .'Choose that major, or rename the file.',
                ]);
            }
        }
    }

    /** Whether the normalized file name contains the program's name (and " major in <major>"), as a whole phrase. */
    private function names(string $actual, array $program): bool
    {
        $suffix = $program['major_name'] !== null ? ' major in '.$program['major_name'] : '';
        foreach (array_unique([$program['base_program_name'], $program['source_base_program_name'] ?? $program['base_program_name']]) as $name) {
            $pattern = '/(?<![\pL\pN])'.preg_quote($this->normalize($name.$suffix), '/').'(?![\pL\pN])/u';
            if (preg_match($pattern, $actual)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/[\s_-]+/u', ' ', $text)));
    }
}
