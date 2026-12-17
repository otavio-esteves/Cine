<?php

return [
    'pgsql_sslmode' => env('DB_SSLMODE', 'prefer'),
    'pgsql_sslrootcert' => env('DB_SSLROOTCERT'),
    'revision' => is_file(base_path('REVISION')) ? trim(file_get_contents(base_path('REVISION')) ?: '') : '',
];
