<?php

namespace App\Services;

use App\Models\EmailVerification;
use App\Models\User;
use Propaganistas\LaravelDisposableEmail\Facades\DisposableDomains;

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
            'mailbox_confidence' => 'unconfirmed',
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
            $result['status'] = EmailVerification::STATUS_DIRTY;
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

        // $disposable = $this->disposableDomains->check($domain);
        // $roleBased = in_array(strtolower($localPart), config('verification.role_prefixes', []), true);
        // $result['disposable_status'] = $disposable['status'];
        // $result['role_status'] = $roleBased ? 'detected' : 'not_detected';
        // $evidence['disposable'] = $disposable;
        // $evidence['role'] = [
        //     'source' => 'config.role_prefixes', 'status' => $result['role_status'],
        //     'response_message' => $roleBased ? 'Local-part matches a configured role mailbox prefix.' : 'Local-part did not match configured role mailbox prefixes.',
        //     'is_conclusive' => true,
        // ];

        $isDisposable = DisposableDomains::isDisposable($email);
        $disposable = [
            'source' => 'propaganistas_disposable_email',
            'status' => $isDisposable ? 'detected' : 'not_detected',
            'response_code' => null,
            'response_message' => $isDisposable ? 'Domain is in the disposable list.' : 'Domain is not in the disposable list.',
            'error_details' => null,
            'is_conclusive' => $isDisposable,
            'metadata' => [],
        ];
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

        // $result = array_merge($result, $this->classify($result));
        // $result['evidence'] = $evidence;
        $result = array_merge($result, $this->classify(array_merge($result, [
        'evidence' => $evidence,
        'smtp_evidence' => $smtp,
        ])));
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
        // $mailboxConfidence = $smtp['status'] === 'rejected' && ($smtp['is_conclusive'] ?? false)
        //     ? 'rejected'
        //     : 'unconfirmed';
        // $classification = ['mailbox_confidence' => $mailboxConfidence];
        $mailboxConfidence = 'unconfirmed';
        if ($smtp['status'] === 'rejected' && ($smtp['is_conclusive'] ?? false)) {
            $mailboxConfidence = 'rejected';
        } elseif ($smtp['status'] === 'accepted' && ($result['catch_all_status'] ?? '') === 'not_catch_all') {
            $mailboxConfidence = 'likely';
        }
        $classification = ['mailbox_confidence' => $mailboxConfidence];

        if (($result['syntax_status'] ?? 'unknown') === 'fail') {
            return array_merge($classification, ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'The address does not have valid email syntax.']);
        }

        if (($result['domain_status'] ?? 'unknown') === 'fail') {
            return array_merge($classification, ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'No domain DNS records were found.']);
        }

        if (($result['mx_status'] ?? 'unknown') === 'fail') {
            return array_merge($classification, ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'No usable mail-routing configuration was found.']);
        }

        if (($result['spam_trap_status'] ?? 'unknown') === 'detected') {
            return array_merge($classification, ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'The address matched a known spam-trap record.']);
        }

        if ($mailboxConfidence === 'rejected') {
            return array_merge($classification, ['status' => EmailVerification::STATUS_DIRTY, 'remarks' => 'The MX server returned a reliable explicit mailbox-unavailable response.']);
        }

        if (($result['suppression_status'] ?? 'unknown') === 'suppressed'
            || ($result['disposable_status'] ?? 'unknown') === 'detected'
            || ($result['role_status'] ?? 'unknown') === 'detected'
            || ($result['catch_all_status'] ?? 'unknown') === 'catch_all') {
            return array_merge($classification, ['status' => EmailVerification::STATUS_RISKY, 'remarks' => $this->riskReason($result)]);
        }

        if (($result['syntax_status'] ?? 'unknown') !== 'pass'
            || ($result['domain_status'] ?? 'unknown') !== 'pass'
            || ! in_array($result['mx_status'] ?? 'unknown', ['pass', 'fallback'], true)) {
            return array_merge($classification, ['status' => EmailVerification::STATUS_UNKNOWN, 'remarks' => 'Required syntax, domain, or mail-routing evidence is missing or inconclusive.']);
        }

        $evidence = $result['evidence'] ?? [];
        $syntaxEvidence = $result['syntax_evidence'] ?? $evidence['syntax'] ?? null;
        $domainEvidence = $result['domain_evidence'] ?? $evidence['domain'] ?? null;
        $mxEvidence = $result['mx_evidence'] ?? $evidence['mx'] ?? null;
        $essentialChecks = [
            [$syntaxEvidence, $result['syntax_status']],
            [$domainEvidence, $result['domain_status']],
            [$mxEvidence, $result['mx_status']],
        ];
        foreach ($essentialChecks as [$essentialEvidence, $expectedStatus]) {
            if (! is_array($essentialEvidence)
                || ! ($essentialEvidence['is_conclusive'] ?? false)
                || ($essentialEvidence['status'] ?? null) !== $expectedStatus) {
                return array_merge($classification, ['status' => EmailVerification::STATUS_UNKNOWN, 'remarks' => 'Required syntax, domain, or mail-routing evidence is missing or inconclusive.']);
            }
        }

        return array_merge($classification, ['status' => EmailVerification::STATUS_CLEAN, 'remarks' => 'No known negative signals were found; SMTP does not confirm mailbox existence.']);
    }

    private function riskReason(array $result): string
    {
        $reasons = [];
        if (($result['spam_trap_status'] ?? 'unknown') === 'detected') $reasons[] = 'matched a known spam-trap reputation entry';
        if (($result['suppression_status'] ?? 'unknown') === 'suppressed') $reasons[] = 'is present on a complaint, unsubscribe, or user suppression list';
        if (($result['disposable_status'] ?? 'unknown') === 'detected') $reasons[] = 'uses a domain in the local disposable-domain dataset';
        if (($result['role_status'] ?? 'unknown') === 'detected') $reasons[] = 'uses a configured role-mailbox prefix';
        if (($result['catch_all_status'] ?? 'unknown') === 'catch_all') $reasons[] = 'the domain appears to accept random recipients';

        return 'Risky because the address '.implode('; ', $reasons).'.';
    }
}