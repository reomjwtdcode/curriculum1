<?php

namespace App\Data\Curriculum;

final class ReviewChange
{
    public function __construct(
        public readonly string $action,
        public readonly string $token,
        public readonly ?string $remarkKey,
        public readonly string $actorId,
    ) {
    }
}
