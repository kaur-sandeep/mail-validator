<?php

namespace Tests\Feature;

use App\Exports\EmailListExport;
use App\Jobs\ProcessEmailList;
use App\Jobs\ReverifyEmailList;
use App\Jobs\ReverifyEmailVerification;
use App\Models\CreditTransaction;
use App\Models\EmailList;
use App\Models\EmailVerification;
use App\Models\User;
use App\Models\VerificationJob;
use App\Services\EmailVerificationService;
use App\Services\EmailListRowProcessor;
use App\Services\VerificationEvidenceWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class EmailListWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_upload_mapping_and_queue_processing_preserve_duplicates_without_double_charge(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create(['credits' => 5]);
        $file = UploadedFile::fake()->createWithContent('contacts.csv', "Name,Email\nFirst,broken-address\nSecond,broken-address\n");

        $upload = $this->actingAs($user)->post(route('lists.store'), ['file' => $file]);
        $upload->assertSessionHasNoErrors();
        $list = EmailList::query()->firstOrFail();

        $upload->assertRedirect(route('lists.show', $list));
        $this->assertSame(['Name', 'Email'], $list->original_columns);
        $this->assertSame('needs_column_selection', $list->status);
        Storage::disk('local')->assertExists($list->file_path);

        $this->post(route('lists.process', $list), ['email_column_index' => 1])
            ->assertRedirect(route('lists.show', $list));
        $list->refresh();
        $verificationJob = $list->jobs()->firstOrFail();

        (new ProcessEmailList($list->id, $verificationJob->id))->handle(
            app(EmailListRowProcessor::class),
            app(\App\Services\EmailListInsightService::class),
        );

        $this->assertSame('completed', $list->fresh()->status);
        $this->assertSame(2, $list->fresh()->processed_rows);
        $this->assertSame(1, $list->fresh()->duplicate_rows);
        $this->assertSame(4, $user->fresh()->credits);
        $this->assertSame(1, CreditTransaction::query()->where('reason', 'single_email_verification')->count());
        $this->assertSame(2, EmailVerification::query()->where('email_list_id', $list->id)->count());
        $this->assertSame(2, \App\Models\VerificationEvidence::query()->whereIn('email_verification_id', $list->verifications()->pluck('id'))->where('layer', 'syntax')->count());
        $this->assertSame(2, $list->fresh()->insight->total_emails);
        $this->assertEquals(100, $list->fresh()->insight->invalid_percentage);
        $this->assertEquals(100, $list->fresh()->insight->estimated_bounce_exposure);
        $this->actingAs($user)->get(route('lists.show', $list))
            ->assertOk()
            ->assertSee('2 (100.00%)');
        $this->assertSame('Second', $list->verifications()->where('source_row_number', 3)->firstOrFail()->source_data[0]);
        $this->assertStringContainsString('Duplicate of source row 2', $list->verifications()->where('source_row_number', 3)->firstOrFail()->remarks);
    }

    public function test_admin_bulk_verification_is_unlimited_at_zero_credits(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'credits' => 0]);
        $list = $admin->emailLists()->create([
            'name' => 'Admin list',
            'original_filename' => 'admin.csv',
            'file_path' => 'email-lists/admin.csv',
            'file_type' => 'csv',
            'original_columns' => ['Email'],
            'email_column_index' => 0,
            'status' => 'processing',
        ]);

        app(EmailListRowProcessor::class)->process($list, 1, ['broken-address']);

        $this->assertSame(0, $admin->fresh()->credits);
        $this->assertSame('Dirty', $list->verifications()->firstOrFail()->status);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $admin->id,
            'email_list_id' => null,
            'amount' => 0,
            'balance_after' => 0,
            'reason' => 'admin_unlimited_verification',
        ]);
    }

    public function test_queued_list_can_be_stopped_before_processing(): void
    {
        $user = User::factory()->create();
        $list = $user->emailLists()->create([
            'name' => 'Queued list', 'original_filename' => 'queued.csv',
            'file_path' => '', 'file_type' => 'csv', 'original_columns' => ['Email'],
            'email_column_index' => 0, 'status' => 'queued',
        ]);
        $job = $list->jobs()->create([
            'batch_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'first_row_number' => 2, 'last_row_number' => 3, 'status' => 'queued',
        ]);

        $this->actingAs($user)->get(route('lists.index'))->assertOk()->assertSee('Stop');
        $this->actingAs($user)->from(route('lists.index'))->post(route('lists.stop', $list))
            ->assertRedirect(route('lists.index'))
            ->assertSessionHas('status', 'Queued list cancelled before processing.');

        $this->assertSame('cancelled', $list->fresh()->status);
        $this->assertSame('cancelled', $job->fresh()->status);
        (new ProcessEmailList($list->id, $job->id))->handle(
            app(EmailListRowProcessor::class),
            app(\App\Services\EmailListInsightService::class),
        );
        $this->assertSame(0, $list->verifications()->count());
    }

    public function test_processing_list_stop_finishes_without_starting_more_rows(): void
    {
        $user = User::factory()->create();
        $list = $user->emailLists()->create([
            'name' => 'Active list', 'original_filename' => 'active.csv',
            'file_path' => '', 'file_type' => 'csv', 'original_columns' => ['Email'],
            'email_column_index' => 0, 'status' => 'processing',
        ]);
        $job = $list->jobs()->create([
            'batch_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'first_row_number' => 2, 'last_row_number' => 3, 'status' => 'processing',
        ]);

        $this->actingAs($user)->post(route('lists.stop', $list))->assertRedirect();
        $this->assertSame('stopping', $list->fresh()->status);

        app(EmailListRowProcessor::class)->process($list, 2, ['person@example.test']);
        $this->assertSame(0, $list->verifications()->count());

        (new ProcessEmailList($list->id, $job->id))->handle(
            app(EmailListRowProcessor::class),
            app(\App\Services\EmailListInsightService::class),
        );

        $this->assertSame('cancelled', $list->fresh()->status);
        $this->assertSame('cancelled', $job->fresh()->status);
    }

    public function test_cancelled_list_can_resume_without_reprocessing_saved_rows(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create(['credits' => 5]);
        $path = 'email-lists/resume.csv';
        Storage::disk('local')->put($path, "Email\nbroken-address\nalso-broken\n");
        $list = $user->emailLists()->create([
            'name' => 'Cancelled list', 'original_filename' => 'resume.csv',
            'file_path' => $path, 'file_type' => 'csv', 'original_columns' => ['Email'],
            'email_column_index' => 0, 'status' => 'cancelled',
            'total_rows' => 2, 'processed_rows' => 1, 'duplicate_rows' => 0,
        ]);
        $list->verifications()->create([
            'user_id' => $user->id, 'source_row_number' => 2, 'email' => 'broken-address',
            'syntax_status' => 'fail', 'status' => 'Dirty', 'source_data' => ['broken-address'],
        ]);
        $job = $list->jobs()->create([
            'batch_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'first_row_number' => 2, 'last_row_number' => 2, 'status' => 'cancelled',
        ]);

        $this->actingAs($user)->get(route('lists.index'))->assertOk()->assertSee('Resume');
        $this->actingAs($user)->post(route('lists.resume', $list))
            ->assertRedirect(route('lists.show', $list))
            ->assertSessionHas('status', 'List queued to resume. Previously processed rows will be kept.');

        $this->assertSame('queued', $list->fresh()->status);
        $this->assertSame(1, $list->fresh()->processed_rows);
        $this->assertSame(0, $list->fresh()->duplicate_rows);
        $this->assertSame('queued', $job->fresh()->status);
        Queue::assertPushed(ProcessEmailList::class, fn ($queued): bool => $queued->emailListId === $list->id);

        (new ProcessEmailList($list->id, $job->id))->handle(
            app(EmailListRowProcessor::class),
            app(\App\Services\EmailListInsightService::class),
        );

        $this->assertSame('completed', $list->fresh()->status);
        $this->assertSame(2, $list->fresh()->processed_rows);
        $this->assertSame(2, $list->verifications()->count());
        $this->assertSame(4, $user->fresh()->credits);
        $this->assertSame(1, $list->verifications()->where('email', 'broken-address')->count());
    }

    public function test_list_results_and_upload_are_private_to_the_owner(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $list = $owner->emailLists()->create([
            'name' => 'Private',
            'original_filename' => 'private.csv',
            'file_path' => 'email-lists/private.csv',
            'file_type' => 'csv',
            'original_columns' => ['Email'],
            'email_column_index' => 0,
            'status' => 'completed',
        ]);

        $this->actingAs($other)->get(route('lists.show', $list))->assertNotFound();
        $this->actingAs($other)->get(route('lists.progress', $list))->assertNotFound();
        $this->post(route('lists.stop', $list))->assertNotFound();
    }

    public function test_completed_list_can_queue_reverification_of_saved_addresses(): void
    {
        Bus::fake();
        $user = User::factory()->create();
        $list = $user->emailLists()->create([
            'name' => 'Archive', 'original_filename' => 'archive.csv',
            'file_path' => '', 'file_type' => 'csv', 'original_columns' => ['Email'],
            'email_column_index' => 0, 'status' => 'completed',
        ]);
        $list->verifications()->create(['user_id' => $user->id, 'email' => 'person@example.test']);
        $list->verifications()->create(['user_id' => $user->id, 'email' => '']);

        $this->actingAs($user)
            ->post(route('lists.reverify', $list))
            ->assertRedirect(route('lists.show', $list))
            ->assertSessionHas('status', 'Re-verification queued for 1 saved email addresses. Previous evidence will be preserved.');

        Bus::assertBatched(fn ($batch): bool => $batch->name === 'Re-verify email list '.$list->id
            && $batch->jobs->first() instanceof ReverifyEmailList);
        $this->get(route('lists.show', $list))
            ->assertOk()
            ->assertSee('Mailbox confidence')
            ->assertSee('Unconfirmed')
            ->assertSee('Re-verify list');
    }

    public function test_reverification_updates_existing_row_and_appends_evidence_without_charging(): void
    {
        $user = User::factory()->create(['credits' => 7]);
        $list = $user->emailLists()->create([
            'name' => 'Archive', 'original_filename' => 'archive.csv',
            'file_path' => '', 'file_type' => 'csv', 'original_columns' => ['Email'],
            'email_column_index' => 0, 'status' => 'completed',
        ]);
        $verification = $list->verifications()->create([
            'user_id' => $user->id, 'email' => 'person@example.test',
            'status' => 'Unknown', 'smtp_status' => 'not_checked',
        ]);
        $verification->evidence()->create([
            'layer' => 'smtp', 'source' => 'old-run', 'status' => 'not_checked',
            'response_message' => 'Historical evidence', 'is_conclusive' => false,
        ]);
        $runUuid = (string) \Illuminate\Support\Str::uuid();
        $result = [
            'email' => 'person@example.test', 'syntax_status' => 'pass', 'domain_status' => 'pass',
            'mx_status' => 'pass', 'smtp_status' => 'accepted', 'mailbox_confidence' => 'unconfirmed',
            'spam_trap_status' => 'unknown', 'suppression_status' => 'not_suppressed',
            'disposable_status' => 'not_detected', 'role_status' => 'not_detected',
            'catch_all_status' => 'unknown', 'status' => 'Clean',
            'remarks' => 'No known negative signals were found.',
            'evidence' => [
                'smtp' => ['source' => 'new-run', 'status' => 'accepted', 'response_message' => 'Inconclusive', 'is_conclusive' => false],
            ],
        ];
        $verifier = \Mockery::mock(EmailVerificationService::class);
        $verifier->shouldReceive('verify')->once()->with('person@example.test', \Mockery::type(User::class))->andReturn($result);

        (new ReverifyEmailVerification($verification->id, $runUuid))->handle($verifier, app(VerificationEvidenceWriter::class));

        $this->assertSame('Clean', $verification->fresh()->status);
        $this->assertSame('unconfirmed', $verification->fresh()->mailbox_confidence);
        $this->assertSame(2, $verification->evidence()->where('layer', 'smtp')->count());
        $this->assertDatabaseHas('verification_evidence', [
            'email_verification_id' => $verification->id,
            'layer' => 'smtp', 'source' => 'old-run', 'response_message' => 'Historical evidence',
        ]);
        $this->assertDatabaseHas('verification_evidence', [
            'email_verification_id' => $verification->id,
            'layer' => 'smtp', 'source' => 'new-run', 'run_uuid' => $runUuid,
        ]);
        $this->assertSame(7, $user->fresh()->credits);
    }

    public function test_all_lists_page_shows_owned_lists_with_search_and_status_filters(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $processing = $owner->emailLists()->create([
            'name' => 'Current campaign', 'original_filename' => 'current.csv',
            'file_path' => 'email-lists/current.csv', 'file_type' => 'csv',
            'original_columns' => ['Email'], 'email_column_index' => 0,
            'status' => 'processing', 'total_rows' => 100, 'processed_rows' => 40,
        ]);
        $completed = $owner->emailLists()->create([
            'name' => 'June archive', 'original_filename' => 'june.csv',
            'file_path' => 'email-lists/june.csv', 'file_type' => 'csv',
            'original_columns' => ['Email'], 'email_column_index' => 0,
            'status' => 'completed', 'total_rows' => 20, 'processed_rows' => 20,
        ]);
        $other->emailLists()->create([
            'name' => 'Private other list', 'original_filename' => 'private.csv',
            'file_path' => 'email-lists/private.csv', 'file_type' => 'csv',
            'original_columns' => ['Email'], 'email_column_index' => 0,
            'status' => 'completed',
        ]);

        $this->actingAs($owner)
            ->get(route('lists.index'))
            ->assertOk()
            ->assertSee('Current campaign')
            ->assertSee('June archive')
            ->assertDontSee('Private other list')
            ->assertSee('2 uploaded lists');

        $this->get(route('lists.index', ['status' => 'processing']))
            ->assertOk()
            ->assertSee('Current campaign')
            ->assertDontSee('June archive');

        $this->get(route('lists.index', ['search' => 'june.csv']))
            ->assertOk()
            ->assertSee('June archive')
            ->assertDontSee('Current campaign');
    }

    public function test_export_escapes_spreadsheet_formula_prefixes(): void
    {
        $list = new EmailList(['original_columns' => ['Name', 'Email']]);
        $export = new EmailListExport($list);
        $verification = new EmailVerification([
            'source_data' => ['=2+2', '@SUM(A1:A2)'],
            'email' => 'safe@example.test',
            'syntax_status' => 'pass',
            'domain_status' => 'pass',
            'mx_status' => 'pass',
            'smtp_status' => 'not_checked',
            'spam_trap_status' => 'unknown',
            'disposable_status' => 'not_detected',
            'role_status' => 'not_detected',
            'catch_all_status' => 'unknown',
            'status' => EmailVerification::STATUS_UNKNOWN,
            'remarks' => 'Unconfirmed',
        ]);

        $row = $export->map($verification);

        $this->assertSame("'=2+2", $row[0]);
        $this->assertSame("'@SUM(A1:A2)", $row[1]);
    }

    public function test_expired_private_upload_is_deleted_but_saved_rows_remain(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('email-lists/expired.csv', "Email\nold@example.test\n");
        $user = User::factory()->create();
        $list = $user->emailLists()->create([
            'name' => 'Expired', 'original_filename' => 'expired.csv',
            'file_path' => 'email-lists/expired.csv', 'file_type' => 'csv',
            'original_columns' => ['Email'], 'email_column_index' => 0,
            'status' => 'completed', 'total_rows' => 1, 'processed_rows' => 1,
            'upload_expires_at' => now()->subDay(),
        ]);
        $list->verifications()->create([
            'user_id' => $user->id, 'source_row_number' => 2,
            'email' => 'old@example.test', 'status' => 'Unknown',
        ]);

        Artisan::call('mailgauge:purge-uploads');

        Storage::disk('local')->assertMissing('email-lists/expired.csv');
        $this->assertSame('', $list->fresh()->file_path);
        $this->assertNull($list->fresh()->upload_expires_at);
        $this->assertSame(1, $list->verifications()->count());
    }
}