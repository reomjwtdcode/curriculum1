<?php

namespace App\Data\Curriculum;

final class VersionChange
{
    public function __construct(
        public readonly int $version,
        public readonly int $expectedVersion,
        public readonly string $actorId,
    ) {
    }
}
