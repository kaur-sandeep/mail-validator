<?php

namespace Tests\Feature;

use App\Models\DisposableEmailDomain;
use App\Models\EmailVerification;
use App\Jobs\EnrichEmailVerification;
use App\Models\User;
use App\Models\VerificationDataset;
use App\Services\CatchAllDetectionService;
use App\Services\DisposableEmailDomainService;
use App\Services\EmailVerificationService;
use App\Services\VerificationEvidenceWriter;
use App\Services\Smtp\SmtpConnection;
use App\Services\Smtp\SmtpConnectionFactory;
use App\Services\Smtp\NativeSmtpConnectionFactory;
use App\Services\SmtpProbeService;
use App\Services\SuppressionListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class SelfHostedVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_smtp_uses_configured_timeouts_and_never_sends_data(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_connection_timeout' => 7,
            'verification.smtp_timeout' => 11,
            'verification.smtp_max_checks_per_minute' => 10,
            'verification.smtp_retries' => 0,
        ]);
        RateLimiter::clear('verification:smtp:global');
        $connection = new FakeSmtpConnection([
            $this->smtpReply(220, 'mx ready'),
            $this->smtpReply(250, 'hello'),
            $this->smtpReply(250, 'sender ok'),
            $this->smtpReply(250, 'recipient accepted'),
        ]);
        $factory = new FakeSmtpConnectionFactory([$connection]);

        $result = (new SmtpProbeService($factory))->verify('person@example.test', ['mx.example.test']);

        $this->assertSame('accepted', $result['status']);
        $this->assertFalse($result['is_conclusive']);
        $this->assertSame(7, $factory->lastConnectionTimeout);
        $this->assertSame(11, $factory->lastReadTimeout);
        $this->assertSame([
            'EHLO mailgauge.example.test',
            'MAIL FROM:<validator@example.test>',
            'RCPT TO:<person@example.test>',
            'QUIT',
        ], $connection->commands);
        $this->assertFalse(collect($connection->commands)->contains(fn (string $command): bool => str_starts_with($command, 'DATA')));
        $this->assertTrue($connection->closed);
    }

    public function test_smtp_falls_back_to_helo_and_only_explicit_550_5_1_1_is_negative_evidence(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_max_checks_per_minute' => 10,
            'verification.smtp_retries' => 0,
        ]);
        RateLimiter::clear('verification:smtp:global');
        $connection = new FakeSmtpConnection([
            $this->smtpReply(220, 'mx ready'),
            $this->smtpReply(500, 'EHLO unsupported'),
            $this->smtpReply(250, 'HELO accepted'),
            $this->smtpReply(250, 'sender ok'),
            $this->smtpReply(550, '5.1.1 User unknown'),
        ]);
        $result = (new SmtpProbeService(new FakeSmtpConnectionFactory([$connection])))->verify('absent@example.test', ['mx.example.test']);

        $this->assertSame('rejected', $result['status']);
        $this->assertTrue($result['is_conclusive']);
        $this->assertContains('HELO mailgauge.example.test', $connection->commands);
        $this->assertTrue($connection->closed);
    }

    public function test_smtp_retries_temporary_greeting_failures(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_max_checks_per_minute' => 10,
            'verification.smtp_retries' => 1,
            'verification.smtp_retry_delay_seconds' => 0,
        ]);
        RateLimiter::clear('verification:smtp:global');
        $temporaryConnection = new FakeSmtpConnection([$this->smtpReply(421, 'try again later')]);
        $healthyConnection = new FakeSmtpConnection([
            $this->smtpReply(220, 'ready'), $this->smtpReply(250, 'hello'),
            $this->smtpReply(250, 'sender'), $this->smtpReply(250, 'accepted'),
        ]);
        $factory = new FakeSmtpConnectionFactory([$temporaryConnection, $healthyConnection]);

        $result = (new SmtpProbeService($factory))->verify('person@example.test', ['mx.example.test']);

        $this->assertSame('accepted', $result['status']);
        $this->assertTrue($temporaryConnection->closed);
        $this->assertTrue($healthyConnection->closed);
        $this->assertSame(2, $factory->connectionCount);
    }

    public function test_smtp_rate_limit_stops_before_opening_another_socket(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_max_checks_per_minute' => 1,
            'verification.smtp_retries' => 0,
        ]);
        RateLimiter::clear('verification:smtp:global');
        $connection = new FakeSmtpConnection([
            $this->smtpReply(220, 'ready'), $this->smtpReply(250, 'hello'),
            $this->smtpReply(250, 'sender'), $this->smtpReply(250, 'accepted'),
        ]);
        $factory = new FakeSmtpConnectionFactory([$connection]);
        $service = new SmtpProbeService($factory);

        $first = $service->verify('first@example.test', ['mx.example.test']);
        $second = $service->verify('second@example.test', ['mx.example.test']);

        $this->assertSame('accepted', $first['status']);
        $this->assertSame('unknown', $second['status']);
        $this->assertSame(1, $factory->connectionCount);
    }

    public function test_native_smtp_factory_rejects_private_mx_addresses_before_connecting(): void
    {
        $result = (new NativeSmtpConnectionFactory())->connect('127.0.0.1', 25, 1, 1);

        $this->assertNull($result['connection']);
        $this->assertStringContainsString('public IP', $result['error']['message']);
    }

    public function test_smtp_tries_secondary_mx_after_primary_blocks_probing(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_max_checks_per_minute' => 10,
            'verification.smtp_retries' => 1,
        ]);
        RateLimiter::clear('verification:smtp:global');
        $primary = new FakeSmtpConnection([$this->smtpReply(220, 'ready'), $this->smtpReply(550, 'probing blocked')]);
        $secondary = new FakeSmtpConnection([
            $this->smtpReply(220, 'ready'), $this->smtpReply(250, 'hello'),
            $this->smtpReply(250, 'sender'), $this->smtpReply(250, 'accepted'),
        ]);
        $factory = new FakeSmtpConnectionFactory([$primary, $secondary]);

        $result = (new SmtpProbeService($factory))->verify('person@example.test', ['mx1.example.test', 'mx2.example.test']);

        $this->assertSame('accepted', $result['status']);
        $this->assertSame('mx2.example.test', $result['metadata']['mx_host']);
        $this->assertTrue($primary->closed);
        $this->assertTrue($secondary->closed);
    }

    public function test_catch_all_comparison_stays_unknown_when_smtp_responses_are_inconclusive(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.catch_all_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_max_checks_per_minute' => 10,
            'verification.smtp_retries' => 0,
        ]);
        RateLimiter::clear('verification:smtp:global');
        Cache::forget('verification:catch-all:'.sha1('example.test'));
        $targetConnection = new FakeSmtpConnection([
            $this->smtpReply(220, 'ready'), $this->smtpReply(250, 'hello'),
            $this->smtpReply(250, 'sender'), $this->smtpReply(250, 'accepted'),
        ]);
        $randomConnection = new FakeSmtpConnection([
            $this->smtpReply(220, 'ready'), $this->smtpReply(250, 'hello'),
            $this->smtpReply(250, 'sender'), $this->smtpReply(250, 'accepted'),
        ]);
        $smtp = new SmtpProbeService(new FakeSmtpConnectionFactory([$targetConnection, $randomConnection]));
        $target = $smtp->verify('person@example.test', ['mx.example.test']);
        $catchAll = (new CatchAllDetectionService($smtp))->check('example.test', 'person@example.test', $target, ['mx.example.test']);

        $this->assertSame('unknown', $catchAll['status']);
        $this->assertFalse($catchAll['is_conclusive']);
        $this->assertStringContainsString('not proof that the mailbox exists', $target['response_message']);
        $this->assertStringContainsString('cannot conclusively establish catch-all behavior', $catchAll['response_message']);
        $this->assertStringStartsWith('RCPT TO:<', $randomConnection->commands[2]);
    }

    public function test_smtp_temporary_and_blocked_probes_are_reported_as_unknown(): void
    {
        config([
            'verification.smtp_enabled' => true,
            'verification.smtp_mail_from' => 'validator@example.test',
            'verification.smtp_helo_domain' => 'mailgauge.example.test',
            'verification.smtp_max_checks_per_minute' => 10,
            'verification.smtp_retries' => 0,
        ]);
        RateLimiter::clear('verification:smtp:global');
        $timeout = (new SmtpProbeService(new FakeSmtpConnectionFactory([
            new FakeSmtpConnection([$this->smtpReply(421, 'try again later')]),
        ])))->verify('person@example.test', ['mx.example.test']);
        $blocked = (new SmtpProbeService(new FakeSmtpConnectionFactory([
            new FakeSmtpConnection([$this->smtpReply(550, 'probing refused')]),
        ])))->verify('person@example.test', ['mx.example.test']);

        $this->assertSame('unknown', $timeout['status']);
        $this->assertSame('temporary', $timeout['metadata']['probe_outcome']);
        $this->assertSame('unknown', $blocked['status']);
        $this->assertSame('blocked', $blocked['metadata']['probe_outcome']);
        $this->assertFalse($timeout['is_conclusive']);
        $this->assertFalse($blocked['is_conclusive']);
    }

    public function test_disposable_dataset_updater_records_cc0_source_and_matches_subdomains(): void
    {
        $url = 'https://datasets.example.test/disposable.conf';
        $path = storage_path('framework/testing/disposable-domains-'.Str::uuid().'.conf');
        config([
            'verification.disposable_dataset_url' => $url,
            'verification.disposable_dataset_location' => $path,
        ]);
        Http::fake([$url => Http::response("# CC0 domain list\nmailinator.test\nyopmail.test\n", 200)]);

        $this->artisan('mailgauge:datasets:disposable-update')->assertExitCode(0);

        $this->assertDatabaseHas('verification_datasets', [
            'dataset_key' => 'disposable_email_domains',
            'license' => 'CC0-1.0',
            'record_count' => 2,
        ]);
        $this->assertDatabaseHas('disposable_email_domains', ['domain' => 'mailinator.test']);
        $this->assertSame('detected', app(DisposableEmailDomainService::class)->check('sub.mailinator.test')['status']);
        $this->assertFileExists($path);
        File::delete($path);
    }

    public function test_reputation_import_requires_provenance_and_matches_exact_spam_trap_address(): void
    {
        $path = storage_path('framework/testing/traps-'.Str::uuid().'.txt');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "trap@example.test\nnot-an-email\n");

        $this->artisan('mailgauge:reputation:import', ['path' => $path])->assertExitCode(1);
        $this->artisan('mailgauge:reputation:import', [
            'path' => $path,
            '--source' => 'Test licensed suppression file',
            '--license' => 'CC0-1.0',
            '--dataset' => 'test-traps',
        ])->assertExitCode(0);

        $match = app(SuppressionListService::class)->check('trap@example.test', null);
        $miss = app(SuppressionListService::class)->check('other@example.test', null);
        $this->assertSame('detected', $match['spam_trap_status']);
        $this->assertSame('unknown', $miss['spam_trap_status']);
        $this->assertDatabaseHas('verification_datasets', ['dataset_key' => 'test-traps', 'license' => 'CC0-1.0', 'record_count' => 1]);
        File::delete($path);
    }

    public function test_suppressions_are_account_scoped_and_accept_complaint_and_unsubscribe_reasons(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $service = app(SuppressionListService::class);
        $service->add('person@example.test', 'user_suppression', $owner);
        $service->add('stop@example.test', 'unsubscribe', $owner);

        $this->assertSame('suppressed', $service->check('person@example.test', $owner)['suppression_status']);
        $this->assertSame('not_suppressed', $service->check('person@example.test', $other)['suppression_status']);
        $this->assertSame('unknown', $service->check('person@example.test', $owner)['spam_trap_status']);
    }

    public function test_user_can_manage_own_suppression_entries_only(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)->post(route('settings.suppressions.store'), [
            'email' => 'stop@example.test', 'reason' => 'unsubscribe',
        ])->assertRedirect();
        $entry = $owner->suppressionEntries()->firstOrFail();

        $this->actingAs($owner)->get(route('settings.suppressions'))->assertOk()->assertSee('stop@example.test');
        $this->actingAs($other)->delete(route('settings.suppressions.destroy', $entry))->assertNotFound();
        $this->actingAs($owner)->delete(route('settings.suppressions.destroy', $entry))->assertForbidden();
        $manualEntry = app(SuppressionListService::class)->add('manual@example.test', 'user_suppression', $owner);
        $this->actingAs($owner)->delete(route('settings.suppressions.destroy', $manualEntry))->assertRedirect();
        $this->assertDatabaseMissing('suppression_entries', ['id' => $manualEntry->id]);
        $this->assertDatabaseHas('suppression_entries', ['id' => $entry->id]);
    }

    public function test_queued_enrichment_persists_smtp_and_catch_all_evidence(): void
    {
        $user = User::factory()->create();
        $verification = $user->verifications()->create([
            'email' => 'person@example.test', 'syntax_status' => 'pass', 'domain_status' => 'pass',
            'mx_status' => 'pass', 'smtp_status' => 'not_checked', 'spam_trap_status' => 'unknown',
            'suppression_status' => 'not_suppressed', 'disposable_status' => 'not_detected',
            'role_status' => 'not_detected', 'catch_all_status' => 'unknown', 'status' => 'Unknown',
        ]);
        $layers = [
            'domain_status' => 'pass', 'mx_status' => 'pass',
            'domain_evidence' => ['source' => 'fake-dns', 'status' => 'pass', 'response_message' => 'Domain records found', 'is_conclusive' => true],
            'mx_evidence' => ['source' => 'fake-dns', 'status' => 'pass', 'response_message' => 'MX found', 'is_conclusive' => true],
            'smtp' => ['source' => 'fake-smtp', 'status' => 'accepted', 'response_code' => 250, 'response_message' => 'Accepted but inconclusive', 'is_conclusive' => false],
            'catch_all' => ['source' => 'fake-catch-all', 'status' => 'unknown', 'response_message' => 'No comparison', 'is_conclusive' => false],
        ];
        $verifier = \Mockery::mock(EmailVerificationService::class);
        $verifier->shouldReceive('verifyQueuedNetworkLayers')->once()->withArgs(fn ($model): bool => $model->id === $verification->id)->andReturn($layers);
        $verifier->shouldReceive('classify')->once()->andReturn(['status' => 'Unknown', 'remarks' => 'Still inconclusive']);

        (new EnrichEmailVerification($verification->id))->handle($verifier, app(VerificationEvidenceWriter::class));

        $this->assertSame('accepted', $verification->fresh()->smtp_status);
        $this->assertSame('Unknown', $verification->fresh()->status);
        $this->assertSame(4, $verification->evidence()->count());
        $this->assertDatabaseHas('verification_evidence', [
            'email_verification_id' => $verification->id,
            'layer' => 'smtp', 'response_code' => 250, 'is_conclusive' => false,
        ]);
    }

    public function test_failed_enrichment_records_unknown_evidence_instead_of_a_success(): void
    {
        $user = User::factory()->create();
        $verification = $user->verifications()->create([
            'email' => 'person@example.test', 'status' => 'Unknown', 'smtp_status' => 'not_checked',
        ]);

        (new EnrichEmailVerification($verification->id))->failed(new \RuntimeException('worker timeout'));

        $this->assertSame('unknown', $verification->fresh()->smtp_status);
        $this->assertDatabaseHas('verification_evidence', [
            'email_verification_id' => $verification->id,
            'layer' => 'smtp', 'status' => 'unknown', 'source' => 'queue_worker',
            'is_conclusive' => false,
        ]);
    }

    public function test_classification_separates_quality_from_mailbox_confidence(): void
    {
        $base = [
            'syntax_status' => 'pass', 'domain_status' => 'pass', 'mx_status' => 'pass',
            'disposable_status' => 'not_detected', 'role_status' => 'not_detected',
            'suppression_status' => 'not_suppressed', 'spam_trap_status' => 'unknown',
            'smtp_status' => 'not_checked', 'catch_all_status' => 'unknown',
            'evidence' => [
                'syntax' => ['status' => 'pass', 'is_conclusive' => true],
                'domain' => ['status' => 'pass', 'is_conclusive' => true],
                'mx' => ['status' => 'pass', 'is_conclusive' => true],
            ],
        ];
        $cases = [
            'inconclusive network checks' => [[], 'Clean', 'unconfirmed'],
            'accepted SMTP remains unconfirmed' => [[
                'smtp_status' => 'accepted',
                'smtp_evidence' => ['status' => 'accepted', 'is_conclusive' => false],
                'catch_all_status' => 'unknown',
            ], 'Clean', 'unconfirmed'],
            'inconclusive catch-all comparison does not raise mailbox confidence' => [[
                'smtp_status' => 'accepted',
                'smtp_evidence' => ['status' => 'accepted', 'is_conclusive' => false],
                'catch_all_status' => 'not_catch_all',
            ], 'Clean', 'unconfirmed'],
            'implicit MX fallback is usable' => [[
                'mx_status' => 'fallback', 'evidence' => ['mx' => ['status' => 'fallback']],
            ], 'Clean', 'unconfirmed'],
            'invalid syntax' => [['syntax_status' => 'fail'], 'Dirty', 'unconfirmed'],
            'missing syntax evidence' => [['syntax_status' => 'unknown'], 'Unknown', 'unconfirmed'],
            'nonexistent domain' => [['domain_status' => 'fail'], 'Dirty', 'unconfirmed'],
            'missing domain evidence' => [['domain_status' => 'unknown'], 'Unknown', 'unconfirmed'],
            'no usable MX' => [['mx_status' => 'fail'], 'Dirty', 'unconfirmed'],
            'missing MX evidence' => [['mx_status' => 'not_checked'], 'Unknown', 'unconfirmed'],
            'inconclusive essential evidence' => [[
                'evidence' => ['domain' => ['is_conclusive' => false]],
            ], 'Unknown', 'unconfirmed'],
            'mismatched essential evidence' => [[
                'evidence' => ['mx' => ['status' => 'fail']],
            ], 'Unknown', 'unconfirmed'],
            'known spam trap' => [['spam_trap_status' => 'detected'], 'Dirty', 'unconfirmed'],
            'reliable SMTP rejection' => [[
                'smtp_status' => 'rejected',
                'smtp_evidence' => ['status' => 'rejected', 'is_conclusive' => true],
            ], 'Dirty', 'rejected'],
            'inconclusive SMTP rejection' => [[
                'smtp_status' => 'rejected',
                'smtp_evidence' => ['status' => 'rejected', 'is_conclusive' => false],
            ], 'Clean', 'unconfirmed'],
            'disposable address' => [['disposable_status' => 'detected'], 'Risky', 'unconfirmed'],
            'role-based address' => [['role_status' => 'detected'], 'Risky', 'unconfirmed'],
            'known catch-all' => [['catch_all_status' => 'catch_all'], 'Risky', 'unconfirmed'],
            'suppressed address' => [['suppression_status' => 'suppressed'], 'Risky', 'unconfirmed'],
        ];

        foreach ($cases as $name => [$overrides, $expectedStatus, $expectedConfidence]) {
            $result = app(EmailVerificationService::class)->classify(array_replace_recursive($base, $overrides));

            $this->assertSame($expectedStatus, $result['status'], $name);
            $this->assertSame($expectedConfidence, $result['mailbox_confidence'], $name);
        }

        config(['verification.classification.risky_on_suppression' => false]);
        $suppressed = app(EmailVerificationService::class)->classify(array_merge($base, ['suppression_status' => 'suppressed']));
        $this->assertSame('Risky', $suppressed['status']);
    }

    private function smtpReply(int $code, string $message): array
    {
        return ['code' => $code, 'message' => $code.' '.$message, 'error' => null, 'timed_out' => false];
    }
}

class FakeSmtpConnection implements SmtpConnection
{
    public array $commands = [];
    public bool $closed = false;

    public function __construct(private array $responses) {}

    public function writeCommand(string $command): bool
    {
        $this->commands[] = $command;

        return true;
    }

    public function readResponse(): array
    {
        return array_shift($this->responses) ?? ['code' => null, 'message' => '', 'error' => 'missing_fake_response', 'timed_out' => false];
    }

    public function close(): void
    {
        $this->closed = true;
    }
}

class FakeSmtpConnectionFactory implements SmtpConnectionFactory
{
    public ?int $lastConnectionTimeout = null;
    public ?int $lastReadTimeout = null;
    public int $connectionCount = 0;

    public function __construct(private array $connections) {}

    public function connect(string $host, int $port, int $connectionTimeout, int $readTimeout): array
    {
        $this->connectionCount++;
        $this->lastConnectionTimeout = $connectionTimeout;
        $this->lastReadTimeout = $readTimeout;

        return ['connection' => array_shift($this->connections), 'error' => null, 'timed_out' => false];
    }
}