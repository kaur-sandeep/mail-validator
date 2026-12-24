@extends('layouts.app')

@section('title', $emailList->name)
@section('section', $emailList->name)
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><p class="eyebrow mb-2">Email list · {{ strtoupper($emailList->file_type) }}</p><h1 class="page-title h2 mb-1">{{ $emailList->name }}</h1><p class="text-secondary mb-0">{{ $emailList->original_filename }}</p></div>
    @if ($emailList->status === 'completed')
        <div class="d-flex flex-wrap gap-2">
            <form class="d-flex gap-2" method="GET" action="{{ route('lists.export', $emailList) }}">
                <select class="form-select" name="status" aria-label="Export status"><option value="all">All results</option><option value="clean">Clean</option><option value="dirty">Dirty</option><option value="risky">Risky</option><option value="unknown">Unknown</option></select>
                <select class="form-select" name="format" aria-label="Export format"><option value="csv">CSV</option><option value="xlsx">XLSX</option><option value="json">JSON</option></select>
                <button class="btn btn-outline-primary" type="submit">Export</button>
            </form>
            <form method="POST" action="{{ route('lists.reverify', $emailList) }}">
                @csrf
                <button class="btn btn-outline-secondary" type="submit">Re-verify list</button>
            </form>
        </div>
    @endif
</div>
@if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
@if ($emailList->status === 'needs_column_selection' || $emailList->status === 'failed')
    <section class="content-panel p-3 p-md-4 mb-3" style="max-width: 780px">
        <h2 class="h5">Choose the email column</h2>
        @if ($emailList->status === 'failed') <p class="text-danger small">The previous processing attempt failed. You can retry after checking the upload and queue worker.</p> @endif
        <form method="POST" action="{{ route('lists.process', $emailList) }}" class="d-flex flex-wrap gap-2 align-items-end">
            @csrf
            <div class="flex-grow-1"><label class="form-label" for="email_column_index">Email address column</label><select class="form-select" id="email_column_index" name="email_column_index" required>@foreach ($emailList->original_columns as $index => $column)<option value="{{ $index }}">{{ $column !== '' ? $column : 'Column '.($index + 1) }}</option>@endforeach</select></div>
            <button class="btn btn-primary" type="submit">Start processing</button>
        </form>
    </section>
@elseif (in_array($emailList->status, ['queued', 'processing'], true))
    <section class="content-panel p-3 p-md-4 mb-3" data-progress-url="{{ route('lists.progress', $emailList) }}">
        <div class="d-flex justify-content-between"><span class="fw-semibold" data-progress-status>{{ ucfirst($emailList->status) }}</span><span class="small text-secondary" data-progress-count>{{ number_format($emailList->processed_rows) }} / {{ number_format($emailList->total_rows) }}</span></div>
        <div class="progress mt-3" role="progressbar" aria-label="List processing progress" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" data-progress-bar style="width: 0%"></div></div>
        <div class="small text-secondary mt-2">Progress is based on rows persisted by the queue worker.</div>
    </section>
@endif
@if ($emailList->status === 'completed')
    @if ($emailList->insight)
        <section class="content-panel p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2"><div><p class="eyebrow mb-2">List health</p><h2 class="h5">Evidence-based overview</h2></div><span class="badge text-bg-light">{{ str_replace('_', ' ', ucfirst($emailList->insight->campaign_readiness)) }}</span></div>
            <p class="small text-secondary">Potential exposure combines invalid, risky, and unknown results. It is not a measured bounce rate or deliverability guarantee.</p>
            <p class="small text-secondary">Estimated list risk weights Dirty at 100%, Risky at 75%, and Unknown at 35%, then averages across saved rows. It is a local triage score, not predicted campaign performance.</p>
            <div class="row g-2 small">
                @foreach ([
                    'Clean' => [$emailList->insight->clean_percentage, 'clean_count'],
                    'Invalid' => [$emailList->insight->invalid_percentage, 'invalid_count'],
                    'Risky' => [$emailList->insight->risk_percentage, 'risky_count'],
                    'Unknown' => [$emailList->insight->unknown_percentage, 'unknown_count'],
                    'Disposable' => [$emailList->insight->disposable_percentage, 'disposable_count'],
                    'Role-based' => [$emailList->insight->role_percentage, 'role_count'],
                    'Catch-all' => [$emailList->insight->catch_all_percentage, 'catch_all_count'],
                    'Potential exposure' => [$emailList->insight->estimated_bounce_exposure, 'potential_exposure_count'],
                    'Estimated list risk' => [$emailList->insight->estimated_list_risk, null],
                ] as $label => [$percentage, $countKey])
                    <div class="col-6 col-md-3">
                        <span class="text-secondary">{{ $label }}</span>
                        <div class="fw-semibold">
                            @if ($countKey !== null){{ number_format((int) ($insightCounts[$countKey] ?? 0)) }} (@endif{{ number_format((float) $percentage, 2) }}%@if ($countKey !== null))@endif
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($emailList->insight->recommended_actions)<ul class="small text-secondary mt-3 mb-0">@foreach ($emailList->insight->recommended_actions as $action)<li>{{ $action }}</li>@endforeach</ul>@endif
        </section>
    @endif
    <div class="row g-3 mb-3">
        @foreach (['Total rows' => $emailList->total_rows, 'Processed' => $emailList->processed_rows, 'Duplicate rows' => $emailList->duplicate_rows] as $label => $value)
            <div class="col-6 col-lg-4"><div class="stat-panel p-3"><div class="eyebrow mb-2">{{ $label }}</div><div class="stat-number">{{ number_format($value) }}</div></div></div>
        @endforeach
    </div>
    <section class="content-panel p-3 mb-3">
        <form method="GET" action="{{ route('lists.show', $emailList) }}" class="row g-2 align-items-end">
            <div class="col-sm-5"><label class="form-label small" for="search">Search email</label><input class="form-control" id="search" name="search" value="{{ $search }}" placeholder="name@example.com"></div>
            <div class="col-sm-4"><label class="form-label small" for="filter">Filter results</label><select class="form-select" id="filter" name="filter">@foreach (['all' => 'All', 'clean' => 'Clean', 'dirty' => 'Dirty', 'risky' => 'Risky', 'unknown' => 'Unknown', 'disposable' => 'Disposable', 'role' => 'Role-based', 'catch_all' => 'Catch-all'] as $value => $label)<option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-sm-3 d-flex gap-2"><button class="btn btn-outline-primary" type="submit">Apply</button><a class="btn btn-outline-secondary" href="{{ route('lists.show', $emailList) }}">Clear</a></div>
        </form>
    </section>
    <section class="content-panel p-3">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr>@foreach ($emailList->original_columns as $column)<th>{{ $column }}</th>@endforeach<th>Syntax</th><th>Domain</th><th>MX</th><th>SMTP</th><th>Mailbox confidence</th><th>Spam trap</th><th>Suppression</th><th>Disposable</th><th>Role-based</th><th>Catch-all</th><th>Status</th><th>Remarks</th></tr></thead>
            <tbody>
            @forelse ($verifications as $verification)
                <tr>@foreach ($emailList->original_columns as $index => $column)<td>{{ $verification->source_data[$index] ?? '' }}</td>@endforeach<td>{{ $verification->syntax_status }}</td><td>{{ $verification->domain_status }}</td><td>{{ $verification->mx_status }}</td><td>{{ $verification->smtp_status }}</td><td>{{ ucfirst($verification->mailbox_confidence) }}</td><td>{{ $verification->spam_trap_status }}</td><td>{{ $verification->suppression_status }}</td><td>{{ $verification->disposable_status }}</td><td>{{ $verification->role_status }}</td><td>{{ $verification->catch_all_status }}</td><td><span class="result-chip status-{{ strtolower($verification->status) }}">{{ $verification->status }}</span></td><td>{{ $verification->remarks }}</td></tr>
            @empty
                <tr><td colspan="{{ count($emailList->original_columns) + 12 }}" class="text-center text-secondary py-4">No verification rows match this filter.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="mt-3">{{ $verifications->links() }}</div>
    </section>
@endif
@endsection