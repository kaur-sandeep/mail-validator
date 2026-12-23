@extends('layouts.app')

@section('title', 'Suppression list')
@section('section', 'Suppression list')
@section('content')
<div class="mb-4"><p class="eyebrow mb-2">Recipient safety</p><h1 class="page-title h2 mb-1">Suppression list</h1><p class="text-secondary mb-0">Addresses marked as complaints or unsubscribed are classified as risky for your account.</p></div>
@if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
@if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
<section class="content-panel p-3 p-md-4 mb-3" style="max-width: 800px">
    <h2 class="h5">Add a suppressed address</h2>
    <form method="POST" action="{{ route('settings.suppressions.store') }}" class="row g-2 align-items-end">@csrf
        <div class="col-md-6"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" maxlength="320" required></div>
        <div class="col-md-4"><label class="form-label" for="reason">Reason</label><select class="form-select" id="reason" name="reason"><option value="user_suppression">Manual suppression</option><option value="complaint">Complaint</option><option value="unsubscribe">Unsubscribe</option></select></div>
        <div class="col-md-2"><button class="btn btn-primary" type="submit">Add</button></div>
    </form>
</section>
<section class="content-panel p-3 p-md-4"><h2 class="h5 mb-3">Your entries</h2><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Email</th><th>Reason</th><th>Date added</th><th></th></tr></thead><tbody>
    @forelse ($entries as $entry)<tr><td>{{ $entry->normalized_email }}</td><td>{{ str_replace('_', ' ', ucfirst($entry->reason)) }}</td><td>{{ $entry->suppressed_at?->format('M j, Y') }}</td><td>@if ($entry->reason === 'user_suppression')<form method="POST" action="{{ route('settings.suppressions.destroy', $entry) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form>@else<span class="small text-secondary">Protected</span>@endif</td></tr>@empty<tr><td colspan="4" class="text-secondary">No personal suppression entries.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $entries->links() }}</div></section>
@endsection