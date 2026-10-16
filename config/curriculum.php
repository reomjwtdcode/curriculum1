<?php

return [
    'temporary_removal_enabled' => env('CURRICULUM_TEMPORARY_REMOVAL_ENABLED', true),
    'connection' => env('CAIS_DB_CONNECTION', 'cais'),
    // Confirmed subject source used by CAIS scheduling.
    'subject_table' => env('CAIS_SUBJECT_TABLE', 'tbl_subjects'),
    'version_table' => 'curriculum_versions',
];
