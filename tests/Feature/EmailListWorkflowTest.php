<?php

namespace Tests\Feature;

use App\Exports\EmailListExport;
use App\Jobs\ProcessEmailList;
use App\Models\CreditTransaction;
use App\Models\EmailList;
use App\Models\EmailVerification;
use App\Models\User;
use App\Services\EmailListRowProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->assertSame('Second', $list->verifications()->where('source_row_number', 3)->firstOrFail()->source_data[0]);
        $this->assertStringContainsString('Duplicate of source row 2', $list->verifications()->where('source_row_number', 3)->firstOrFail()->remarks);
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