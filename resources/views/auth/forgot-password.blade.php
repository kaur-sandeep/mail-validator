@extends('layouts.app')

@section('title', 'Reset password')
@section('content')
<section class="auth-panel p-4 p-md-5">
    <a class="brand-mark text-decoration-none" href="{{ route('login') }}">MailGauge</a>
    <p class="eyebrow mt-4 mb-2">Account recovery</p>
    <h1 class="page-title h2 mb-3">Reset your password</h1>
    <p class="text-secondary">Enter your account email and we will send a reset link.</p>
    @if (session('status')) <div class="alert alert-info">{{ session('status') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <div class="mb-4"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></div>
        <button class="btn btn-primary w-100" type="submit">Send reset link</button>
    </form>
    <p class="small text-center mt-4 mb-0"><a href="{{ route('login') }}">Return to sign in</a></p>
</section>
@endsection