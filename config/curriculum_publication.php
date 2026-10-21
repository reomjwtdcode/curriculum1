<?php

return [
    'catalog' => env('CURRICULUM_DATABASE_CATALOG', false),
    'local_mappings' => env('CURRICULUM_LOCAL_MAPPINGS', false),
    // Enable only after reviewing the target CAIS database and applying its migrations.
    'enabled' => env('CURRICULUM_PUBLICATION_ENABLED', false),
    // Inventory college key => confirmed tbl_college.college_id, used in program review.
    'colleges' => [],
    // Exact manifest entry key => ['course_id' => confirmed integer, 'major_id' => integer or null].
    // Populate from authoritative CAIS records; never guess identifiers from names.
    'programs' => [],
];
