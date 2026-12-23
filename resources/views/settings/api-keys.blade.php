@extends('layouts.app')

@section('title', 'API keys')
@section('section', 'API keys')
@section('content')
<div class="mb-4"><p class="eyebrow mb-2">Developer access</p><h1 class="page-title h2 mb-1">API keys</h1><p class="text-secondary mb-0">Keys are shown once at creation. Only their SHA-256 hashes are stored.</p></div>
@if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
@if (session('newApiKey'))
    <div class="alert alert-warning"><div class="fw-semibold mb-2">Copy this key now. It will not be shown again.</div><code class="text-break">{{ session('newApiKey') }}</code></div>
@endif
@if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
<section class="content-panel p-3 p-md-4 mb-3">
    <h2 class="h5">Create API key</h2>
    <form method="POST" action="{{ route('settings.api-keys.store') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-8"><label class="form-label" for="name">Key name</label><input class="form-control" id="name" name="name" placeholder="Production integration" maxlength="80" required></div>
        <div class="col-md-4"><button class="btn btn-primary" type="submit">Generate key</button></div>
    </form>
</section>
<section class="content-panel p-3 p-md-4 mb-3">
    <h2 class="h5 mb-3">Your keys</h2>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Name</th><th>Prefix</th><th>Last used</th><th>Usage records</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse ($keys as $key)
            <tr><td>{{ $key->name }}</td><td><code>{{ $key->key_prefix }}…</code></td><td>{{ $key->last_used_at?->diffForHumans() ?? 'Never' }}</td><td>{{ number_format($key->usage_logs_count) }}</td><td>{{ $key->revoked_at ? 'Revoked' : 'Active' }}</td><td>@if (!$key->revoked_at)<form method="POST" action="{{ route('settings.api-keys.revoke', $key) }}" onsubmit="return confirm('Revoke this key? Existing integrations will stop working.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Revoke</button></form>@endif</td></tr>
        @empty
            <tr><td colspan="6" class="text-secondary">No API keys created.</td></tr>
        @endforelse
    </tbody></table></div>
</section>
<section class="content-panel p-3 p-md-4">
    <h2 class="h5 mb-3">Recent API usage</h2>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Endpoint</th><th>Method</th><th>Status</th><th>Requests</th><th>When</th></tr></thead><tbody>
        @forelse ($usage as $entry)<tr><td><code>{{ $entry->endpoint }}</code></td><td>{{ $entry->http_method }}</td><td>{{ $entry->status_code }}</td><td>{{ $entry->request_count }}</td><td>{{ $entry->created_at->diffForHumans() }}</td></tr>@empty<tr><td colspan="5" class="text-secondary">No API usage recorded.</td></tr>@endforelse
    </tbody></table></div>
</section>
<p class="small mt-3"><a href="{{ route('api.documentation') }}">API documentation</a></p>
@endsection
