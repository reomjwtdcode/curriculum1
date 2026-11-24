<?php

return [
    'temporary_removal_enabled' => env('CURRICULUM_TEMPORARY_REMOVAL_ENABLED', true),
    'connection' => env('CAIS_DB_CONNECTION', 'cais'),
    // Confirmed subject source used by CAIS scheduling.
    'subject_table' => env('CAIS_SUBJECT_TABLE', 'tbl_subjects'),
    'version_table' => 'curriculum_versions',
    // Footer of both Program of Study versions. The template's code is a temporary placeholder until the real
    // form code is issued; change it here (or in .env, quoted) without touching the PDF. An empty value falls back
    // to the placeholder (env() returns '' for "KEY=", not its default).
    'program_of_study_form_code' => env('CURRICULUM_PROGRAM_OF_STUDY_FORM_CODE') ?: 'ACA.XXX.YYY.F.00X (Revision No. X; MM DD, YYYY)',
];
