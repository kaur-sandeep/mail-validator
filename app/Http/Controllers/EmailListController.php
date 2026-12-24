<?php

namespace App\Http\Controllers;

use App\Exports\EmailListExport;
use App\Imports\CaptureListHeadingsImport;
use App\Jobs\ProcessEmailList;
use App\Jobs\ReverifyEmailList;
use App\Models\EmailList;
use App\Models\EmailVerification;
use App\Models\VerificationJob;
use App\Services\EmailListInsightService;
use Illuminate\Bus\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class EmailListController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'needs_column_selection', 'queued', 'processing', 'stopping', 'cancelled', 'completed', 'failed'])],
        ]);
        $lists = $request->user()->emailLists();
        $statusCounts = (clone $lists)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $query = (clone $lists)->latest();
        $search = trim($data['search'] ?? '');
        $status = $data['status'] ?? 'all';

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('original_filename', 'like', '%'.$search.'%');
            });
        }

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        return view('lists.index', [
            'lists' => $query->paginate(20)->withQueryString(),
            'statusCounts' => $statusCounts,
            'search' => $search,
            'status' => $status,
            'totalLists' => (clone $lists)->count(),
        ]);
    }

    public function create(): View
    {
        return view('lists.upload');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:'.config('verification.upload_max_kilobytes')],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $file = $request->file('file');
        $fileType = strtolower($file->getClientOriginalExtension());
        $path = $file->store('email-lists', 'local');

        try {
            if ($fileType === 'txt') {
                $columns = ['Email'];
            } elseif ($fileType === 'csv') {
                $source = new \SplFileObject(Storage::disk('local')->path($path), 'r');
                $columns = array_map('strval', $source->fgetcsv() ?: []);
            } else {
                HeadingRowFormatter::default('none');
                $capture = new CaptureListHeadingsImport();
                Excel::import($capture, $path, 'local');
                $columns = $capture->headings;
            }

            if ($columns === []) {
                throw new \RuntimeException('The uploaded file does not contain a readable header row.');
            }

            $list = $request->user()->emailLists()->create([
                'name' => $request->input('name') ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'original_filename' => basename($file->getClientOriginalName()),
                'file_path' => $path,
                'file_type' => $fileType,
                'original_columns' => $columns,
                'email_column_index' => 0,
                'status' => 'needs_column_selection',
                'upload_expires_at' => now()->addDays(30),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            report($exception);

            return back()->withErrors(['file' => 'The file could not be read. Check the file format and try again.']);
        }

        return redirect()->route('lists.show', $list)->with('status', 'Upload stored privately. Choose the email column to start processing.');
    }

    public function show(Request $request, EmailList $emailList): View
    {
        $this->authorizeList($request, $emailList);

        $query = $emailList->verifications()->orderBy('source_row_number');
        $filter = $request->query('filter', 'all');
        $search = trim((string) $request->query('search', ''));

        if (in_array($filter, ['clean', 'dirty', 'risky', 'unknown'], true)) {
            $query->where('status', ucfirst($filter));
        } elseif ($filter === 'disposable') {
            $query->where('disposable_status', 'detected');
        } elseif ($filter === 'role') {
            $query->where('role_status', 'detected');
        } elseif ($filter === 'catch_all') {
            $query->where('catch_all_status', 'detected');
        } else {
            $filter = 'all';
        }

        if ($search !== '') {
            $query->where('email', 'like', '%'.$search.'%');
        }

        $insightCounts = [];
        if ($emailList->status === 'completed') {
            $insightCounts = (array) $emailList->verifications()
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS clean_count,
                    COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS invalid_count,
                    COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS risky_count,
                    COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS unknown_count,
                    COALESCE(SUM(CASE WHEN disposable_status = ? THEN 1 ELSE 0 END), 0) AS disposable_count,
                    COALESCE(SUM(CASE WHEN role_status = ? THEN 1 ELSE 0 END), 0) AS role_count,
                    COALESCE(SUM(CASE WHEN catch_all_status = ? THEN 1 ELSE 0 END), 0) AS catch_all_count,
                    COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) AS potential_exposure_count',
                    ['Clean', 'Dirty', 'Risky', 'Unknown', 'detected', 'detected', 'catch_all', 'Dirty', 'Risky', 'Unknown'],
                )
                ->first()
                ?->toArray() ?? [];
        }

        return view('lists.show', [
            'emailList' => $emailList,
            'verifications' => $query->paginate(50)->withQueryString(),
            'insightCounts' => $insightCounts,
            'filter' => $filter,
            'search' => $search,
        ]);
    }

    public function process(Request $request, EmailList $emailList): RedirectResponse
    {
        $this->authorizeList($request, $emailList);
        abort_if($emailList->file_path === '', 410, 'The source upload has expired.');
        abort_unless(in_array($emailList->status, ['needs_column_selection', 'failed'], true), 409);

        $data = $request->validate([
            'email_column_index' => ['required', 'integer', 'min:0', 'max:'.(count($emailList->original_columns) - 1)],
        ]);

        $emailList->update([
            'email_column_index' => (int) $data['email_column_index'],
            'status' => 'queued',
            'processed_rows' => 0,
            'duplicate_rows' => 0,
            'completed_at' => null,
        ]);
        $batchUuid = (string) Str::uuid();
        $jobRecord = $emailList->jobs()->where('status', 'failed')->latest()->first();
        if ($jobRecord) {
            $jobRecord->update([
                'batch_uuid' => $batchUuid,
                'first_row_number' => $emailList->file_type === 'txt' ? 1 : 2,
                'last_row_number' => max(1, $emailList->total_rows),
                'status' => 'queued',
                'failure_reason' => null,
                'started_at' => null,
                'finished_at' => null,
            ]);
        } else {
            $jobRecord = VerificationJob::query()->create([
                'email_list_id' => $emailList->id,
                'batch_uuid' => $batchUuid,
                'first_row_number' => $emailList->file_type === 'txt' ? 1 : 2,
                'last_row_number' => max(1, $emailList->total_rows),
                'status' => 'queued',
            ]);
        }

        ProcessEmailList::dispatch($emailList->id, $jobRecord->id)->afterCommit();

        return redirect()->route('lists.show', $emailList)->with('status', 'List queued for verification.');
    }

    public function stop(Request $request, EmailList $emailList): RedirectResponse
    {
        $this->authorizeList($request, $emailList);
        abort_unless(in_array($emailList->status, ['queued', 'processing'], true), 409);

        $currentStatus = $emailList->status;
        $wasQueued = $currentStatus === 'queued';
        $updated = EmailList::query()
            ->whereKey($emailList->id)
            ->where('status', $currentStatus)
            ->update(['status' => $wasQueued ? 'cancelled' : 'stopping']);

        if (! $updated) {
            return back()->withErrors(['list' => 'The list status changed. Refresh and try again.']);
        }

        if ($wasQueued) {
            $emailList->jobs()
                ->whereIn('status', ['queued', 'processing'])
                ->latest()
                ->first()
                ?->update(['status' => 'cancelled', 'finished_at' => now()]);
        }

        return back()->with('status', $wasQueued
            ? 'Queued list cancelled before processing.'
            : 'Stop requested. The current email will finish before processing stops.');
    }

    public function resume(Request $request, EmailList $emailList): RedirectResponse
    {
        $this->authorizeList($request, $emailList);
        abort_if($emailList->file_path === '', 410, 'The source upload has expired.');
        abort_unless($emailList->status === 'cancelled', 409);

        $emailList->update([
            'status' => 'queued',
            'completed_at' => null,
        ]);

        $batchUuid = (string) Str::uuid();
        $jobRecord = $emailList->jobs()->where('status', 'cancelled')->latest()->first();
        $jobData = [
            'batch_uuid' => $batchUuid,
            'first_row_number' => $emailList->file_type === 'txt' ? 1 : 2,
            'last_row_number' => max(1, $emailList->total_rows),
            'status' => 'queued',
            'failure_reason' => null,
            'started_at' => null,
            'finished_at' => null,
        ];

        if ($jobRecord) {
            $jobRecord->update($jobData);
        } else {
            $jobRecord = $emailList->jobs()->create($jobData);
        }

        ProcessEmailList::dispatch($emailList->id, $jobRecord->id)->afterCommit();

        return redirect()->route('lists.show', $emailList)->with('status', 'List queued to resume. Previously processed rows will be kept.');
    }

    public function reverify(Request $request, EmailList $emailList): RedirectResponse
    {
        $this->authorizeList($request, $emailList);
        abort_unless($emailList->status === 'completed', 409);

        $verificationCount = $emailList->verifications()
            ->where('email', '<>', '')
            ->count();

        if ($verificationCount === 0) {
            return redirect()->route('lists.show', $emailList)->with('status', 'No saved email addresses are available to re-verify.');
        }

        $runUuid = (string) Str::uuid();
        $listId = $emailList->id;

        Bus::batch([new ReverifyEmailList($listId, $runUuid)])
            ->name('Re-verify email list '.$listId)
            ->allowFailures()
            ->finally(function (Batch $batch) use ($listId): void {
                $list = EmailList::query()->find($listId);
                if ($list) {
                    app(EmailListInsightService::class)->recompute($list);
                }
            })
            ->dispatch();

        return redirect()->route('lists.show', $emailList)->with('status', 'Re-verification queued for '.$verificationCount.' saved email addresses. Previous evidence will be preserved.');
    }

    public function progress(Request $request, EmailList $emailList): JsonResponse
    {
        $this->authorizeList($request, $emailList);

        return response()->json([
            'status' => $emailList->status,
            'total' => $emailList->total_rows,
            'processed' => $emailList->processed_rows,
            'duplicates' => $emailList->duplicate_rows,
        ]);
    }

    public function export(Request $request, EmailList $emailList)
    {
        $this->authorizeList($request, $emailList);
        $data = $request->validate([
            'format' => ['required', Rule::in(['csv', 'xlsx', 'json'])],
            'status' => ['nullable', Rule::in(['all', 'clean', 'dirty', 'risky', 'unknown'])],
        ]);
        $status = ($data['status'] ?? 'all') === 'all' ? null : $data['status'];
        $filename = 'mailgauge-list-'.$emailList->id.'-'.($status ?? 'all');

        if ($data['format'] === 'json') {
            $query = $emailList->verifications()->when($status, fn ($query) => $query->where('status', ucfirst($status)))->orderBy('source_row_number');
            $columns = $emailList->original_columns;

            return response()->streamDownload(function () use ($query, $columns): void {
                echo '[';
                $first = true;
                foreach ($query->cursor() as $verification) {
                    $sourceData = array_values($verification->source_data ?? []);
                    $row = [];
                    foreach ($columns as $index => $column) {
                        $row[$column] = $sourceData[$index] ?? null;
                    }
                    $row = array_merge($row, [
                        'verified_email' => $verification->email,
                        'syntax' => $verification->syntax_status,
                        'domain' => $verification->domain_status,
                        'mx' => $verification->mx_status,
                        'smtp' => $verification->smtp_status,
                        'mailbox_confidence' => $verification->mailbox_confidence,
                        'spam_trap' => $verification->spam_trap_status,
                        'disposable' => $verification->disposable_status,
                        'role_based' => $verification->role_status,
                        'catch_all' => $verification->catch_all_status,
                        'final_status' => $verification->status,
                        'remarks' => $verification->remarks,
                    ]);
                    echo ($first ? '' : ',').json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                    $first = false;
                }
                echo ']';
            }, $filename.'.json', ['Content-Type' => 'application/json']);
        }

        $writer = $data['format'] === 'csv' ? ExcelWriter::CSV : ExcelWriter::XLSX;

        return Excel::download(new EmailListExport($emailList, $status), $filename.'.'.$data['format'], $writer);
    }

    private function authorizeList(Request $request, EmailList $emailList): void
    {
        abort_unless($emailList->user_id === $request->user()->id || $request->user()->is_admin, 404);
    }
}