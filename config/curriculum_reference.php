<?php

return [
    'connection' => 'cais_migrations',
    // Required explicit local policy. Do not infer CAIS status/type codes.
    // User-authorized placeholders only; 0 is NOT a confirmed CAIS status meaning.
    'course_status' => 0,
    'local_type_placeholder' => 'LOCAL_ONLY',
    // Base-program manifest key => confirmed course_type (maximum 20 characters).
    'course_types' => [],
];
