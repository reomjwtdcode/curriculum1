<?php

namespace App\Http\Resources\Curriculum;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Shared success/error envelope consumed by public/js/shared/http.js. */
class CurriculumResponse extends JsonResource
{
    public static $wrap = null;

    public function __construct(
        ?array $data,
        private readonly string $message = 'Catalog updated.',
        private readonly bool $success = true,
        private readonly ?array $errors = null,
    ) {
        parent::__construct($data);
    }

    public function toArray(Request $request): array
    {
        return [
            'success' => $this->success, 'message' => $this->message,
            'data' => $this->resource, 'errors' => $this->errors,
        ];
    }
}
