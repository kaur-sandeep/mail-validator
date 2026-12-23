<?php

return [
    'signup_credits' => (int) env('VERIFICATION_SIGNUP_CREDITS', 25),
    'upload_max_kilobytes' => (int) env('VERIFICATION_UPLOAD_MAX_KB', 51200),
    'chunk_size' => (int) env('VERIFICATION_CHUNK_SIZE', 500),
    'smtp_timeout' => (int) env('VERIFICATION_SMTP_TIMEOUT', 5),
    'disposable_domains' => array_filter(array_map(
        static fn (string $domain): string => strtolower(trim($domain)),
        explode(',', (string) env('VERIFICATION_DISPOSABLE_DOMAINS', 'mailinator.com,yopmail.com,guerrillamail.com,temp-mail.org'))
    )),
    'role_prefixes' => ['admin', 'billing', 'contact', 'help', 'info', 'office', 'sales', 'support', 'team', 'webmaster'],
];