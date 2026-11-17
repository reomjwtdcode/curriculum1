<?php

namespace App\Data\Curriculum;

final class ProgramSubmission
{
    public function __construct(
        public readonly string $college,
        public readonly string $name,
        public readonly array $majors,
        public readonly ?int $revision,
        public readonly string $checklistStructure = 'separate',
    ) {
    }

    /** Builds the submission from the program form's validated input. */
    public static function fromValidated(array $input): self
    {
        return new self(
            $input['college'],
            $input['name'],
            array_values(array_filter($input['majors'] ?? [], fn ($major) => filled($major['name'] ?? null))),
            isset($input['revision']) ? (int) $input['revision'] : null,
            $input['checklist_structure'] ?? 'separate',
        );
    }
}
