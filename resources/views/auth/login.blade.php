@extends('layouts.app')

@section('title', 'Sign in')
@section('content')
<section class="auth-panel p-4 p-md-5">
    <a class="brand-mark text-decoration-none" href="{{ route('login') }}">MailGauge</a>
    <p class="eyebrow mt-4 mb-2">Welcome back</p>
    <h1 class="page-title h2 mb-4">Sign in to your workspace</h1>
    @if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="email">Email address</label>
            <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="remember" value="1"><span class="form-check-label">Remember me</span></label>
            <a class="small" href="{{ route('password.request') }}">Forgot password?</a>
        </div>
        <button class="btn btn-primary w-100" type="submit">Sign in</button>
    </form>
    <p class="small text-secondary text-center mt-4 mb-0">New to MailGauge? <a href="{{ route('register') }}">Create an account</a></p>
</section>
@endsection