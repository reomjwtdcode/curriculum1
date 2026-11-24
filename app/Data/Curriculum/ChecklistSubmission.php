<?php

namespace App\Data\Curriculum;

/** Validated HTTP input; checklist business rules are checked again by the store. */
final class ChecklistSubmission
{
    public function __construct(
        public readonly string $draftToken,
        public readonly string $owner,
        public readonly array $rows,
        public readonly array $metadata = [],
        public readonly ?array $programOutcomes = null,
        public readonly ?array $programObjectives = null,
        public readonly ?array $curriculumMap = null,
        /** The Chair's semester notes ("{year}-{semester}" => text); null when the client sent none. */
        public readonly ?array $semesterNotes = null,
    ) {
    }
}
