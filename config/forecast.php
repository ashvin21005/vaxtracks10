<?php

return [
    'python_binary' => env('PYTHON_BINARY')
        ?: (PHP_OS_FAMILY === 'Windows' ? base_path('.venv/Scripts/python.exe') : 'python3'),
    'cache_minutes' => 11520, // 8 days: rebuilt weekly by forecast:generate (Mon 02:00) or on demand
    'horizon' => 6,
    'safety_buffer' => 0.15,
];
