<?php

return [
    'connection' => env('CURRICULUM_AUTH_CONNECTION'),
    // The module's own login page and accounts (MD/32). Off: the host CAIS session decides who is signed in.
    'own_login' => env('CURRICULUM_OWN_LOGIN', false),
    // The test accounts' password, on a developer's computer only (`curriculum:make-test-accounts`, MD/32).
    'test_account_password' => env('CURRICULUM_TEST_ACCOUNT_PASSWORD'),
];
