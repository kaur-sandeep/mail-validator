@extends('layouts.app')

@section('title', 'Verify an email')
@section('section', 'Verify an email')
@section('content')
<div class="mb-4"><p class="eyebrow mb-2">Single check</p><h1 class="page-title h2 mb-1">Verify an email address</h1><p class="text-secondary mb-0">Syntax and DNS routing are checked. Mailbox-level signals are reported only when evidence exists.</p></div>
<section class="content-panel p-3 p-md-4" style="max-width: 780px">
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('verifications.store') }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
        <label class="form-label fw-semibold" for="email">Email address</label>
        <div class="input-group input-group-lg">
            <input class="form-control" id="email" name="email" type="text" value="{{ old('email') }}" placeholder="name@example.com" maxlength="320" required autofocus>
            <button class="btn btn-primary px-4" type="submit">Verify</button>
        </div>
        <div class="form-text mt-2">One credit is charged per submitted check, including addresses with invalid syntax.</div>
    </form>
</section>
<section class="content-panel mt-3 p-3 p-md-4" style="max-width: 780px">
    <h2 class="h6">Evidence limits</h2>
    <p class="small text-secondary mb-0">MailGauge does not treat an SMTP connection or server acceptance as proof that a mailbox exists. SMTP, catch-all, and spam-trap checks are currently not performed, so a positive DNS result alone is never labeled Clean.</p>
</section>
@endsection