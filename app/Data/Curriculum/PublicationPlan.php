<?php

namespace App\Data\Curriculum;

final class PublicationPlan
{
    public function __construct(
        public readonly array $record,
        public readonly string $hash,
        public readonly int $courseId,
        public readonly ?int $majorId,
    ) {
    }
}
