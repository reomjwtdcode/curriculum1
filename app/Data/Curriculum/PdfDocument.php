<?php

namespace App\Data\Curriculum;

final class PdfDocument
{
    public function __construct(
        public readonly string $contents,
        public readonly string $filename,
    ) {
    }
}
