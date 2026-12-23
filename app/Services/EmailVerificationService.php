<?php

namespace App\Services;

use App\Models\EmailVerification;

class EmailVerificationService
{
    public function verify(string $email): array
    {
        $email = mb_strtolower(trim($email));
        $syntaxValid = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
        $result = [
            'email' => $email,
            'syntax_status' => $syntaxValid ? 'pass' : 'fail',
            'domain_status' => 'unknown',
            'mx_status' => 'unknown',
            'smtp_status' => 'not_checked',
            'spam_trap_status' => 'unknown',
            'disposable_status' => 'unknown',
            'role_status' => 'unknown',
            'catch_all_status' => 'unknown',
            'status' => EmailVerification::STATUS_UNKNOWN,
            'remarks' => '',
        ];

        if (! $syntaxValid) {
            $result['status'] = EmailVerification::STATUS_DIRTY;
            $result['remarks'] = 'The address does not have valid email syntax.';

            return $result;
        }

        [$localPart, $domain] = explode('@', $email, 2);
        $hasMx = function_exists('checkdnsrr') && checkdnsrr($domain, 'MX');
        $hasAddressRecord = function_exists('checkdnsrr')
            && (checkdnsrr($domain, 'A') || checkdnsrr($domain, 'AAAA'));

        $result['domain_status'] = ($hasMx || $hasAddressRecord) ? 'pass' : 'fail';
        $result['mx_status'] = $hasMx ? 'pass' : ($hasAddressRecord ? 'fallback' : 'fail');

        $disposable = in_array($domain, config('verification.disposable_domains', []), true);
        $roleBased = in_array(strtolower($localPart), config('verification.role_prefixes', []), true);
        $result['disposable_status'] = $disposable ? 'detected' : 'not_detected';
        $result['role_status'] = $roleBased ? 'detected' : 'not_detected';

        if ($result['domain_status'] === 'fail' || $result['mx_status'] === 'fail') {
            $result['status'] = EmailVerification::STATUS_DIRTY;
            $result['remarks'] = 'The domain has no detected mail or address records.';
        } elseif ($disposable || $roleBased) {
            $result['status'] = EmailVerification::STATUS_RISKY;
            $result['remarks'] = $disposable
                ? 'The domain appears on the configured disposable-domain list.'
                : 'This is a role-based mailbox and may not represent an individual recipient.';
        } else {
            $result['remarks'] = 'Syntax and domain routing were checked. Mailbox existence, spam-trap intelligence, and catch-all behavior were not confirmed.';
        }

        return $result;
    }
}