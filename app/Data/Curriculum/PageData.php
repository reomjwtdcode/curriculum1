<?php

namespace App\Data\Curriculum;

final class PageData
{
    public function __construct(
        public readonly string $screen,
        public readonly array $values,
        public readonly array $state = [],
    ) {
    }

    /** The values for Blade, plus which screen `index.blade.php` should include. */
    public function viewData(): array
    {
        return [...$this->values, 'screen' => $this->screen];
    }
}
