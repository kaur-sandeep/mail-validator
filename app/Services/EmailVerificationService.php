<?php

namespace App\Services;

use App\Models\EmailVerification;
use App\Models\User;

class EmailVerificationService
{
    public function __construct(
        private readonly DomainDnsService $dns,
        private readonly DisposableEmailDomainService $disposableDomains,
        private readonly SuppressionListService $suppressions,
        private readonly SmtpProbeService $smtp,
        private readonly CatchAllDetectionService $catchAll,
    ) {}

    public function verify(string $email, ?User $user = null, bool $probeSmtp = true, bool $deferNetwork = false): array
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
            'suppression_status' => 'unknown',
            'disposable_status' => 'unknown',
            'role_status' => 'unknown',
            'catch_all_status' => 'unknown',
            'status' => EmailVerification::STATUS_UNKNOWN,
            'remarks' => '',
            'evidence' => [],
        ];
        $evidence = [
            'syntax' => [
                'source' => 'php_filter_var', 'status' => $syntaxValid ? 'pass' : 'fail',
                'response_message' => $syntaxValid ? 'Address syntax passed filter_var().' : 'Address syntax failed filter_var().',
                'is_conclusive' => true,
            ],
        ];

        if (! $syntaxValid) {
            $result['evidence'] = $evidence;
            $result['status'] = config('verification.classification.dirty_on_syntax_failure')
                ? EmailVerification::STATUS_DIRTY
                : EmailVerification::STATUS_UNKNOWN;
            $result['remarks'] = 'The address does not have valid email syntax.';

            return $result;
        }

        [$localPart, $domain] = explode('@', $email, 2);
        $dns = $deferNetwork
            ? [
                'domain_status' => 'not_checked', 'mx_status' => 'not_checked', 'mx_hosts' => [],
                'domain_evidence' => ['source' => 'queued_dns_lookup', 'status' => 'not_checked', 'response_message' => 'DNS checks are deferred to a queue worker.', 'is_conclusive' => false],
                'mx_evidence' => ['source' => 'queued_dns_lookup', 'status' => 'not_checked', 'response_message' => 'MX checks are deferred to a queue worker.', 'is_conclusive' => false],
            ]
            : $this->dns->lookup($domain);
        $result['domain_status'] = $dns['domain_status'];
        $result['mx_status'] = $dns['mx_status'];
        $evidence['domain'] = $dns['domain_evidence'];
        $evidence['mx'] = $dns['mx_evidence'];

        $disposable = $this->disposableDomains->check($domain);
        $roleBased = in_array(strtolower($localPart), config('verification.role_prefixes', []), true);
        $result['disposable_status'] = $disposable['status'];
        $result['role_status'] = $roleBased ? 'detected' : 'not_detected';
        $evidence['disposable'] = $disposable;
        $evidence['role'] = [
            'source' => 'config.role_prefixes', 'status' => $result['role_status'],
            'response_message' => $roleBased ? 'Local-part matches a configured role mailbox prefix.' : 'Local-part did not match configured role mailbox prefixes.',
            'is_conclusive' => true,
        ];

        $suppression = $this->suppressions->check($email, $user);
        $result['suppression_status'] = $suppression['suppression_status'];
        $result['spam_trap_status'] = $suppression['spam_trap_status'];
        $evidence['suppression'] = $suppression['suppression_evidence'];
        $evidence['spam_trap'] = $suppression['spam_trap_evidence'];

        $smtp = $probeSmtp && ! $deferNetwork
            ? $this->smtp->verify($email, $dns['mx_hosts'])
            : [
                'status' => 'not_checked', 'source' => 'queued_smtp_probe', 'response_code' => null,
                'response_message' => config('verification.smtp_enabled') || $deferNetwork
                    ? 'SMTP probing is deferred to a queue job to avoid blocking the request.'
                    : 'SMTP probing is disabled.',
                'error_details' => null, 'is_conclusive' => false, 'metadata' => [],
            ];
        $result['smtp_status'] = $smtp['status'];
        $evidence['smtp'] = $smtp;

        $catchAll = $probeSmtp && ! $deferNetwork && config('verification.catch_all_enabled')
            ? $this->catchAll->check($domain, $email, $smtp, $dns['mx_hosts'])
            : [
                'status' => 'unknown', 'source' => 'local_smtp_comparison', 'response_code' => null,
                'response_message' => config('verification.catch_all_enabled') || $deferNetwork ? 'Catch-all check awaits queued network probes.' : 'Catch-all probing is disabled.',
                'error_details' => null, 'is_conclusive' => false, 'metadata' => [],
            ];
        $result['catch_all_status'] = $catchAll['status'];
        $evidence['catch_all'] = $catchAll;

        $result = array_merge($result, $this->classify($result));
        $result['evidence'] = $evidence;

        return $result;
    }

    public function verifyQueuedNetworkLayers(EmailVerification $verification): array
    {
        $domain = substr(strrchr($verification->email, '@') ?: '', 1);
        $dns = $this->dns->lookup($domain);
        $smtp = $this->smtp->verify($verification->email, $dns['mx_hosts']);
        $catchAll = config('verification.catch_all_enabled')
            ? $this->catchAll->check($domain, $verification->email, $smtp, $dns['mx_hosts'])
            : [
                'status' => 'unknown', 'source' => 'local_smtp_comparison', 'response_message' => 'Catch-all probing is disabled.',
                'response_code' => null, 'error_details' => null, 'is_conclusive' => false, 'metadata' => [],
            ];

        return [
            'domain_status' => $dns['domain_status'],
            'mx_status' => $dns['mx_status'],
            'domain_evidence' => $dns['domain_evidence'],
            'mx_evidence' => $dns['mx_evidence'],
            'smtp' => $smtp,
            'catch_all' => $catchAll,
        ];
    }

    public function classify(array $result): array
    {
        $smtp = $result['smtp_evidence'] ?? ['status' => $result['smtp_status'] ?? 'not_checked', 'is_conclusive' => false];
        $catchAll = $result['catch_all_evidence'] ?? ['status' => $result['catch_all_status'] ?? 'unknown', 'is_conclusive' => false];

        if (($result['syntax_status'] ?? 'unknown') === 'fail') {
            return [
                'status' => config('verification.classification.dirty_on_syntax_failure') ? EmailVerification::STATUS_DIRTY : EmailVerification::STATUS_UNKNOWN,
                'remarks' => 'The address does not have valid email syntax.',
            ];
        }

        if ((($result['domain_status'] ?? 'unknown') === 'fail' || ($result['mx_status'] ?? 'unknown') === 'fail')
            && config('verification.classification.dirty_on_missing_domain')) {
            return ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'No domain address or mail-routing records were found.'];
        }

        if ($smtp['status'] === 'rejected' && ($smtp['is_conclusive'] ?? false)) {
            return ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'The MX server returned an explicit mailbox-unavailable response. SMTP policy may still affect accuracy.'];
        }

        if ((($result['suppression_status'] ?? 'unknown') === 'suppressed' && config('verification.classification.risky_on_suppression'))
            || ($result['disposable_status'] === 'detected' && config('verification.classification.risky_on_disposable'))
            || ($result['role_status'] === 'detected' && config('verification.classification.risky_on_role'))
            || (($result['catch_all_status'] ?? 'unknown') === 'catch_all' && config('verification.classification.risky_on_catch_all'))
            || $result['spam_trap_status'] === 'detected') {
            return ['status' => EmailVerification::STATUS_RISKY, 'remarks' => $this->riskReason($result)];
        }

        if ($this->hasConclusiveCleanEvidence($result, $smtp, $catchAll)) {
            return ['status' => EmailVerification::STATUS_CLEAN, 'remarks' => 'All configured checks returned conclusive clean evidence.'];
        }

        return ['status' => EmailVerification::STATUS_UNKNOWN, 'remarks' => 'No dirty or risky signal was found, but mailbox existence or reputation remains inconclusive.'];
    }

    private function riskReason(array $result): string
    {
        $reasons = [];
        if ($result['spam_trap_status'] === 'detected') $reasons[] = 'matched a known spam-trap reputation entry';
        if ($result['suppression_status'] === 'suppressed') $reasons[] = 'is present on a complaint, unsubscribe, or user suppression list';
        if ($result['disposable_status'] === 'detected') $reasons[] = 'uses a domain in the local disposable-domain dataset';
        if ($result['role_status'] === 'detected') $reasons[] = 'uses a configured role-mailbox prefix';
        if ($result['catch_all_status'] === 'catch_all') $reasons[] = 'the domain appears to accept random recipients';

        return 'Risky because the address '.implode('; ', $reasons).'.';
    }

    private function hasConclusiveCleanEvidence(array $result, array $smtp, array $catchAll): bool
    {
        return config('verification.classification.clean_requires_conclusive_smtp')
            && $result['domain_status'] === 'pass'
            && $result['mx_status'] === 'pass'
            && $result['disposable_status'] === 'not_detected'
            && $result['role_status'] === 'not_detected'
            && $result['suppression_status'] === 'not_suppressed'
            && $result['spam_trap_status'] === 'not_detected'
            && $result['catch_all_status'] === 'not_catch_all'
            && $smtp['status'] === 'accepted'
            && ($smtp['is_conclusive'] ?? false)
            && ($catchAll['is_conclusive'] ?? false);
    }
}