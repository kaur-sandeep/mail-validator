@extends('layouts.app')

@section('title', 'Verification result')
@section('section', 'Verification result')
@section('content')
<div class="d-flex justify-content-between align-items-start gap-3 mb-4" @if ($verification->domain_status === 'not_checked' || $verification->mx_status === 'not_checked' || (config('verification.smtp_enabled') && $verification->smtp_status === 'not_checked')) data-verification-progress-url="{{ route('verifications.progress', $verification) }}" @endif>
    <div><p class="eyebrow mb-2">Verification result</p><h1 class="page-title h2 mb-1 text-break">{{ $verification->email }}</h1><p class="text-secondary mb-0">Checked {{ $verification->created_at->format('M j, Y · H:i') }}</p></div>
    <div class="d-flex flex-column align-items-end gap-2"><span class="result-chip status-{{ strtolower($verification->status) }}">{{ $verification->status }}</span><span class="badge text-bg-light">Mailbox: {{ ucfirst($verification->mailbox_confidence) }}</span></div>
</div>
<section class="content-panel p-3 p-md-4">
    <p class="text-secondary">{{ $verification->remarks }}</p>
    <p class="small text-secondary">Clean means no known negative signals were found. It does not mean SMTP confirmed that the mailbox exists.</p>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Signal</th><th>Result</th><th>Interpretation</th></tr></thead><tbody>
        @foreach ([
            'Syntax' => [$verification->syntax_status, 'Address structure'],
            'Domain' => [$verification->domain_status, 'Domain DNS records'],
            'MX' => [$verification->mx_status, 'Mail exchanger routing'],
            'SMTP' => [$verification->smtp_status, 'Acceptance is inconclusive and never proves mailbox existence'],
            'Spam trap' => [$verification->spam_trap_status, 'Exact matches only; no match is not proof of absence'],
            'Suppression' => [$verification->suppression_status, 'User-managed complaint, unsubscribe, and suppression entries'],
            'Disposable' => [$verification->disposable_status, 'Compared with the imported local dataset'],
            'Role-based' => [$verification->role_status, 'Shared or functional mailbox pattern'],
            'Catch-all' => [$verification->catch_all_status, 'Domain-level comparison against a random recipient'],
        ] as $signal => [$value, $meaning])
            <tr><td class="fw-semibold">{{ $signal }}</td><td><span class="badge text-bg-light">{{ str_replace('_', ' ', ucfirst($value)) }}</span></td><td class="text-secondary small">{{ $meaning }}@if (in_array($value, ['unknown', 'not_checked', 'temporary', 'blocked'], true))<span class="d-block">This check is inconclusive and does not confirm mailbox existence.</span>@endif</td></tr>
        @endforeach
    </tbody></table></div>
</section>
<section class="content-panel p-3 p-md-4 mt-3">
    <h2 class="h5 mb-3">Evidence details</h2>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Layer</th><th>Source</th><th>Status</th><th>Checked</th><th>Response</th><th>Conclusive</th><th>Error details</th></tr></thead><tbody>
        @forelse ($verification->evidence as $item)
            <tr><td class="fw-semibold">{{ str_replace('_', ' ', ucfirst($item->layer)) }}</td><td>{{ $item->source }}</td><td>{{ str_replace('_', ' ', ucfirst($item->status)) }}</td><td class="text-nowrap">{{ $item->verified_at?->format('M j, Y H:i:s') ?? 'Not checked' }}</td><td>{{ $item->response_code ? $item->response_code.' ' : '' }}{{ $item->response_message }}</td><td>{{ $item->is_conclusive ? 'Yes' : 'No' }}</td><td class="small">{{ $item->error_details ? json_encode($item->error_details) : 'None' }}</td></tr>
        @empty
            <tr><td colspan="7" class="text-secondary">No evidence records are available for this result.</td></tr>
        @endforelse
    </tbody></table></div>
</section>
<a href="{{ route('verifications.create') }}" class="btn btn-primary mt-3">Verify another email</a>
@endsection