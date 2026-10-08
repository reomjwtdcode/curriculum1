<?php

return [
    'python' => env('CURRICULUM_PYTHON', 'python'),
    'python_path' => env('CURRICULUM_PYTHON_PATH', base_path('vendor/pdf-tools')),
    'timeout' => 60,
    'max_pages' => 150,
    'max_kilobytes' => 2048,
];
