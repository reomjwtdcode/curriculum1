<?php

namespace App\Services\Curriculum;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class ProgramOfStudyExtractor {
    public function extract(string $path, ?int $startPage, ?int $endPage): array {
        $command = [
            config('curriculum_imports.python'),
            base_path('scripts/pdf/extract_program_of_study.py'),
            $path,
            '--max-pages', (string) config('curriculum_imports.max_pages'),
        ];
        if ($startPage !== null) {
            array_push($command, '--start', (string) $startPage, '--end', (string) $endPage);
        }
        $process = new Process($command, base_path(), [
            'PYTHONPATH' => config('curriculum_imports.python_path'),
            'PYTHONIOENCODING' => 'utf-8',
        ]);
        $process->setTimeout(config('curriculum_imports.timeout'));
        $process->run();
        $result = json_decode($process->getOutput(), true);
        if (in_array($process->getExitCode(), [2, 3], true) && isset($result['error'])) {
            throw ValidationException::withMessages(['pdf' => $result['error']]);
        }
        if (! $process->isSuccessful() || ! is_array($result) || ! isset($result['subjects'])) {
            throw new \RuntimeException('PDF extraction service failed.');
        }

        return $result;
    }
}
