<?php

return [
    'signup_credits' => (int) env('VERIFICATION_SIGNUP_CREDITS', 25),
    'upload_max_kilobytes' => (int) env('VERIFICATION_UPLOAD_MAX_KB', 51200),
    'chunk_size' => (int) env('VERIFICATION_CHUNK_SIZE', 500),
    'dns_retries' => (int) env('VERIFICATION_DNS_RETRIES', 2),
    'smtp_enabled' => (bool) env('VERIFICATION_SMTP_ENABLED', false),
    'smtp_port' => (int) env('VERIFICATION_SMTP_PORT', 25),
    'smtp_timeout' => (int) env('VERIFICATION_SMTP_TIMEOUT', 5),
    'smtp_connection_timeout' => (int) env('VERIFICATION_SMTP_CONNECTION_TIMEOUT', 3),
    'smtp_max_checks_per_minute' => (int) env('VERIFICATION_SMTP_MAX_PER_MINUTE', 20),
    'smtp_retries' => (int) env('VERIFICATION_SMTP_RETRIES', 1),
    'smtp_retry_delay_seconds' => (int) env('VERIFICATION_SMTP_RETRY_DELAY_SECONDS', 5),
    'smtp_mail_from' => env('VERIFICATION_SMTP_MAIL_FROM'),
    'smtp_helo_domain' => parse_url((string) env('VERIFICATION_SMTP_HELO_DOMAIN', ''), PHP_URL_HOST)
        ?: (env('VERIFICATION_SMTP_HELO_DOMAIN') ?: (parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost')),
    'catch_all_enabled' => (bool) env('VERIFICATION_CATCH_ALL_ENABLED', false),
    'catch_all_cache_minutes' => (int) env('VERIFICATION_CATCH_ALL_CACHE_MINUTES', 1440),
    'disposable_dataset_location' => env('VERIFICATION_DISPOSABLE_DATASET_LOCATION') ?: storage_path('app/private/datasets/disposable_email_blocklist.conf'),
    'disposable_dataset_url' => env('VERIFICATION_DISPOSABLE_DATASET_URL', 'https://raw.githubusercontent.com/disposable-email-domains/disposable-email-domains/main/disposable_email_blocklist.conf'),
    'suppression_list_location' => env('VERIFICATION_SUPPRESSION_LIST_LOCATION') ?: storage_path('app/private/suppressions'),
    'classification' => [
        'dirty_on_syntax_failure' => (bool) env('VERIFICATION_DIRTY_ON_SYNTAX_FAILURE', true),
        'dirty_on_missing_domain' => (bool) env('VERIFICATION_DIRTY_ON_MISSING_DOMAIN', true),
        'risky_on_disposable' => (bool) env('VERIFICATION_RISKY_ON_DISPOSABLE', true),
        'risky_on_role' => (bool) env('VERIFICATION_RISKY_ON_ROLE', true),
        'risky_on_suppression' => (bool) env('VERIFICATION_RISKY_ON_SUPPRESSION', true),
        'risky_on_catch_all' => (bool) env('VERIFICATION_RISKY_ON_CATCH_ALL', true),
        'clean_requires_conclusive_smtp' => (bool) env('VERIFICATION_CLEAN_REQUIRES_CONCLUSIVE_SMTP', true),
    ],
    'role_prefixes' => ['admin', 'billing', 'contact', 'help', 'info', 'office', 'sales', 'support', 'team', 'webmaster'],
];