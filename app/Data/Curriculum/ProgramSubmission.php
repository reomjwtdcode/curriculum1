<?php

namespace App\Data\Curriculum;

final class ProgramSubmission
{
    public function __construct(
        public readonly string $college,
        public readonly string $name,
        public readonly ?string $major,
        public readonly ?int $revision,
    ) {
    }

    public static function fromValidated(array $input): self
    {
        return new self(
            $input['college'], $input['name'], $input['major_name'] ?? null,
            isset($input['revision']) ? (int) $input['revision'] : null,
        );
    }
}
