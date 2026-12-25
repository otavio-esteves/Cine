<?php

return [
    'audit_catalog' => env('CINE_AUDIT_CATALOG', false),
    'catalog_preview' => env('CINE_CATALOG_PREVIEW', false),
    'catalog_preview_host' => env('CINE_CATALOG_PREVIEW_HOST'),
    'imdb_ratings' => env('CINE_IMDB_RATINGS', false),
    'audit_password' => env('CINE_AUDIT_PASSWORD'),
    'restore_mode' => env('CINE_RESTORE_MODE', false),
    'email_code_enabled' => env('CINE_EMAIL_CODE_ENABLED', false),
    'email_code_login_required' => env('CINE_EMAIL_CODE_LOGIN_REQUIRED', false),
    'vod_enabled' => env('CINE_VOD_ENABLED', false),
    'vod_key' => env('CINE_VOD_KEY'),
    'vod_event_key' => env('CINE_VOD_EVENT_KEY'),
    'vod_gateway_url' => env('CINE_VOD_GATEWAY_URL'),
    'vod_gateway_ips' => preg_split('/\s*,\s*/', trim((string) env('CINE_VOD_GATEWAY_IPS', '')), -1, PREG_SPLIT_NO_EMPTY) ?: [],
    'vod_upload_max_bytes' => env('CINE_VOD_UPLOAD_MAX_BYTES', 8 * 1024 * 1024),
    'link_hosts' => array_filter(array_map(trim(...), explode(',', (string) env('CINE_LINK_HOSTS', '')))),
    'embed_hosts' => array_filter(array_map(trim(...), explode(',', (string) env('CINE_EMBED_HOSTS', '')))),
    'pgsql_sslmode' => env('DB_SSLMODE', 'prefer'),
    'pgsql_sslrootcert' => env('DB_SSLROOTCERT'),
    'revision' => is_file(base_path('REVISION')) ? trim(file_get_contents(base_path('REVISION')) ?: '') : '',
];
