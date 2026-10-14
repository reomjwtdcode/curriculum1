<?php

namespace App\Data\Curriculum;

final class CurriculumPageData
{
    public function __construct(
        public readonly string $screen,
        public readonly array $values,
        public readonly array $state = [],
    ) {
    }

    public function viewData(): array
    {
        return [...$this->values, 'screen' => $this->screen];
    }
}
