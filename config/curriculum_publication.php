<?php

return [
    // Enable only after reviewing the target CAIS database and applying its migrations.
    'enabled' => env('CURRICULUM_PUBLICATION_ENABLED', false),
    // Exact manifest entry key => ['course_id' => confirmed integer, 'major_id' => integer or null].
    // Populate from authoritative CAIS records; never guess identifiers from names.
    'programs' => [],
];
