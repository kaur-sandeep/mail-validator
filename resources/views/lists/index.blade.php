@extends('layouts.app')

@section('title', 'All lists')
@section('section', 'All lists')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><p class="eyebrow mb-2">List activity</p><h1 class="page-title h2 mb-1">All lists</h1><p class="text-secondary mb-0">Uploads and verification status for your workspace.</p></div>
    <a class="btn btn-primary" href="{{ route('lists.create') }}">Upload a list</a>
</div>
@if (session('status')) <div class="alert alert-info">{{ session('status') }}</div> @endif
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="stat-panel p-3"><div class="eyebrow mb-2">Total lists</div><div class="stat-number">{{ number_format($totalLists) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-panel p-3"><div class="eyebrow mb-2">In progress</div><div class="stat-number">{{ number_format((int) $statusCounts->get('queued', 0) + (int) $statusCounts->get('processing', 0) + (int) $statusCounts->get('stopping', 0)) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-panel p-3"><div class="eyebrow mb-2">Completed</div><div class="stat-number">{{ number_format((int) $statusCounts->get('completed', 0)) }}</div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-panel p-3"><div class="eyebrow mb-2">Needs attention</div><div class="stat-number">{{ number_format((int) $statusCounts->get('failed', 0) + (int) $statusCounts->get('needs_column_selection', 0) + (int) $statusCounts->get('cancelled', 0)) }}</div></div></div>
</div>
<section class="content-panel p-3 p-md-4">
    <form method="GET" action="{{ route('lists.index') }}" class="row g-2 align-items-end mb-3">
        <div class="col-md-6"><label class="form-label small" for="list-search">Search lists</label><input class="form-control" id="list-search" name="search" value="{{ $search }}" placeholder="List name or uploaded filename"></div>
        <div class="col-md-3"><label class="form-label small" for="list-status">Status</label><select class="form-select" id="list-status" name="status">
            @foreach (['all' => 'All statuses', 'needs_column_selection' => 'Choose email column', 'queued' => 'Queued', 'processing' => 'Processing', 'stopping' => 'Stopping', 'cancelled' => 'Cancelled', 'completed' => 'Completed', 'failed' => 'Failed'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-outline-primary" type="submit">Apply filters</button><a class="btn btn-outline-secondary" href="{{ route('lists.index') }}">Clear</a></div>
    </form>
    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2"><h2 class="h6 mb-0">{{ number_format($lists->total()) }} {{ $status === 'all' && $search === '' ? 'uploaded' : 'matching' }} lists</h2><span class="small text-secondary">Newest first</span></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>List</th><th>Status</th><th style="min-width: 190px">Progress</th><th>Duplicates</th><th>Uploaded</th><th></th></tr></thead>
        <tbody>
        @forelse ($lists as $list)
            @php($statusStyle = match ($list->status) { 'completed' => 'text-bg-success', 'processing' => 'text-bg-primary', 'queued' => 'text-bg-info', 'stopping' => 'text-bg-warning', 'failed' => 'text-bg-danger', default => 'text-bg-secondary' })
            @php($progress = $list->total_rows > 0 ? min(100, (int) floor($list->processed_rows / $list->total_rows * 100)) : 0)
            <tr @if (in_array($list->status, ['queued', 'processing', 'stopping'], true)) data-list-progress-url="{{ route('lists.progress', $list) }}" @endif>
                <td><a class="fw-semibold text-decoration-none" href="{{ route('lists.show', $list) }}">{{ $list->name }}</a><div class="small text-secondary">{{ $list->original_filename }} · {{ strtoupper($list->file_type) }}</div></td>
                <td><span class="badge {{ $statusStyle }}" data-list-status>{{ str_replace('_', ' ', ucfirst($list->status)) }}</span></td>
                <td>
                    <div class="d-flex justify-content-between small mb-1"><span data-list-count>{{ number_format($list->processed_rows) }} / {{ number_format($list->total_rows) }}</span><span data-list-percent>{{ $progress }}%</span></div>
                    <div class="progress" style="height: 6px"><div class="progress-bar bg-success" data-list-bar style="width: {{ $progress }}%"></div></div>
                </td>
                <td>{{ number_format($list->duplicate_rows) }}</td>
                <td class="text-nowrap">{{ $list->created_at->format('M j, Y') }}</td>
                <td><div class="d-flex gap-1">
                    @if (in_array($list->status, ['queued', 'processing'], true))
                        <form method="POST" action="{{ route('lists.stop', $list) }}" data-list-stop>@csrf<button class="btn btn-sm btn-outline-danger" type="submit">Stop</button></form>
                    @elseif ($list->status === 'cancelled' && $list->file_path !== '')
                        <form method="POST" action="{{ route('lists.resume', $list) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Resume</button></form>
                    @endif
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('lists.show', $list) }}">Open</a>
                </div></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center py-5"><div class="fw-semibold">No uploaded lists yet</div><div class="small text-secondary mt-1">Upload a CSV, Excel, or text file to begin.</div><a class="btn btn-primary btn-sm mt-3" href="{{ route('lists.create') }}">Upload a list</a></td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if ($lists->hasPages()) <div class="mt-3">{{ $lists->links() }}</div> @endif
</section>
@endsection