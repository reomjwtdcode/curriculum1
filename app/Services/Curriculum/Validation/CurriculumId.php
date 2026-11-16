<?php

namespace App\Services\Curriculum\Validation;

/** The one definition of a curriculum record ID, used by the module's routes and validation. */
final class CurriculumId
{
    /** manual-… or import-… followed by a 64-character SHA-256 hash. */
    public const PATTERN = '(?:manual|import)-[a-f0-9]{64}';

    /** PATTERN as a full-string regex for preg_match() and 'regex:' validation rules. */
    public const REGEX = '/\A'.self::PATTERN.'\z/';
}
