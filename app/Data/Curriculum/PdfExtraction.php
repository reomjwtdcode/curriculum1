<?php

namespace App\Data\Curriculum;

use Illuminate\Http\UploadedFile;

final class PdfExtraction
{
    public function __construct(
        public readonly UploadedFile $pdf,
        public readonly array $metadata,
        public readonly string $owner,
    ) {
    }
}
