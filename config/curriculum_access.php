<?php

return [
    'local_preview' => env('CURRICULUM_LOCAL_ROLE_PREVIEW', false),
    'connection' => env('CURRICULUM_AUTH_CONNECTION'),
    // The module's own login page and accounts (MD/32). Off: the host CAIS session decides who is signed in.
    'own_login' => env('CURRICULUM_OWN_LOGIN', false),
];
