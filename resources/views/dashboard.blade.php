@extends('layouts.app')

@section('title', 'Overview')
@section('section', 'Overview')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><p class="eyebrow mb-2">Your workspace</p><h1 class="page-title h2 mb-1">Verification overview</h1><p class="text-secondary mb-0">Signals from the email checks you have actually run.</p></div>
    <a href="{{ route('verifications.create') }}" class="btn btn-primary">Verify an email</a>
</div>
<div class="row g-3 mb-4">
    @foreach ([['Total checked', $total, 'all'], ['Clean', $clean, 'clean'], ['Invalid', $dirty, 'dirty'], ['Risky', $risky, 'risky'], ['Unknown', $unknown, 'unknown']] as [$label, $value, $tone])
        <div class="col-6 col-lg">
            <div class="stat-panel h-100 p-3 p-lg-4">
                <div class="eyebrow mb-3">{{ $label }}</div>
                <div class="stat-number">{{ number_format($value) }}</div>
            </div>
        </div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-lg-8">
        <section class="content-panel p-3 p-lg-4 h-100">
            <div class="d-flex justify-content-between align-items-start"><div><p class="eyebrow mb-2">Activity</p><h2 class="h5 mb-0">Verification history</h2></div><span class="small text-secondary">Last 14 days</span></div>
            @php($maxHistory = max(1, (int) $history->max('total')))
            <div class="chart-track mt-4" role="img" aria-label="Verification counts over the last 14 days">
                @foreach ($history as $day)
                    <div class="chart-bar" title="{{ $day['label'] }}: {{ $day['total'] }}" style="height: {{ $day['total'] === 0 ? 0 : max(1, (int) round($day['total'] / $maxHistory * 100)) }}%"></div>
                @endforeach
            </div>
            <div class="d-flex justify-content-between small text-secondary mt-2"><span>{{ $history->first()['label'] }}</span><span>{{ $history->last()['label'] }}</span></div>
            <div class="small text-secondary mt-3">{{ number_format($total) }} verification{{ $total === 1 ? '' : 's' }} recorded</div>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="content-panel p-3 p-lg-4 h-100">
            <p class="eyebrow mb-2">Available balance</p>
            <div class="stat-number">{{ auth()->user()->hasUnlimitedVerifications() ? 'Unlimited' : number_format(auth()->user()->credits) }}</div>
            <div class="small text-secondary mt-2">{{ auth()->user()->hasUnlimitedVerifications() ? 'admin verifications' : 'verification credits' }}</div>
            <div class="border-top mt-4 pt-3 small text-secondary">{{ auth()->user()->hasUnlimitedVerifications() ? 'Admin verifications do not consume credits.' : 'A single check uses one credit. Invalid syntax is also logged as a check.' }}</div>
        </section>
    </div>
</div>
<section class="content-panel mt-3 p-3 p-lg-4">
    <div class="d-flex justify-content-between align-items-center mb-3"><div><p class="eyebrow mb-2">Recent uploads</p><h2 class="h5 mb-0">Email lists</h2></div><a class="small" href="{{ route('lists.create') }}">Upload list</a></div>
    @if ($recentLists->isEmpty())
        <p class="text-secondary small mb-0">No uploaded lists yet. Bulk list processing will appear here once enabled.</p>
    @else
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Status</th><th>Processed</th><th>Created</th></tr></thead><tbody>
            @foreach ($recentLists as $list)<tr><td><a href="{{ route('lists.show', $list) }}">{{ $list->name }}</a></td><td>{{ ucfirst(str_replace('_', ' ', $list->status)) }}</td><td>{{ number_format($list->processed_rows) }} / {{ number_format($list->total_rows) }}</td><td>{{ $list->created_at->format('M j, Y') }}</td></tr>@endforeach
        </tbody></table></div>
    @endif
</section>
<section class="content-panel mt-3 p-3 p-lg-4">
    <div class="mb-3"><p class="eyebrow mb-2">Credits</p><h2 class="h5 mb-0">Recent transactions</h2></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Reason</th><th>Change</th><th>Balance</th></tr></thead><tbody>
        @forelse ($creditTransactions as $transaction)<tr><td>{{ $transaction->created_at->format('M j, Y') }}</td><td>{{ str_replace('_', ' ', ucfirst($transaction->reason)) }}</td><td class="{{ $transaction->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $transaction->amount > 0 ? '+' : '' }}{{ number_format($transaction->amount) }}</td><td>{{ number_format($transaction->balance_after) }}</td></tr>@empty<tr><td colspan="4" class="text-secondary">No credit transactions.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection