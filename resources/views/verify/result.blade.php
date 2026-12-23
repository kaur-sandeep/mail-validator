@extends('layouts.app')

@section('title', 'Verification result')
@section('section', 'Verification result')
@section('content')
<div class="d-flex justify-content-between align-items-start gap-3 mb-4">
    <div><p class="eyebrow mb-2">Verification result</p><h1 class="page-title h2 mb-1 text-break">{{ $verification->email }}</h1><p class="text-secondary mb-0">Checked {{ $verification->created_at->format('M j, Y · H:i') }}</p></div>
    <span class="result-chip status-{{ strtolower($verification->status) }}">{{ $verification->status }}</span>
</div>
<section class="content-panel p-3 p-md-4">
    <p class="text-secondary">{{ $verification->remarks }}</p>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Signal</th><th>Result</th><th>Interpretation</th></tr></thead><tbody>
        @foreach ([
            'Syntax' => [$verification->syntax_status, 'Address structure'],
            'Domain' => [$verification->domain_status, 'Domain DNS records'],
            'MX' => [$verification->mx_status, 'Mail exchanger routing'],
            'SMTP' => [$verification->smtp_status, 'Mailbox acceptance is not verified'],
            'Spam trap' => [$verification->spam_trap_status, 'No trap intelligence source configured'],
            'Disposable' => [$verification->disposable_status, 'Compared with the configured domain list'],
            'Role-based' => [$verification->role_status, 'Shared or functional mailbox pattern'],
            'Catch-all' => [$verification->catch_all_status, 'Catch-all behavior not probed'],
        ] as $signal => [$value, $meaning])
            <tr><td class="fw-semibold">{{ $signal }}</td><td><span class="badge text-bg-light">{{ str_replace('_', ' ', ucfirst($value)) }}</span></td><td class="text-secondary small">{{ $meaning }}</td></tr>
        @endforeach
    </tbody></table></div>
</section>
<a href="{{ route('verifications.create') }}" class="btn btn-primary mt-3">Verify another email</a>
@endsection