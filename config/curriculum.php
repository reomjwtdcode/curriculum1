<?php

return [
    'source' => env('CURRICULUM_SOURCE', 'database'),
    'connection' => env('CAIS_DB_CONNECTION', 'cais'),
    // Confirmed subject source used by CAIS scheduling.
    'subject_table' => env('CAIS_SUBJECT_TABLE', 'tbl_subjects'),
    'version_table' => 'curriculum_versions',
    'effective_table' => 'effective_curricula',
];
