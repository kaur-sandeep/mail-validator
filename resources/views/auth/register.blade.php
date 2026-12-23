@extends('layouts.app')

@section('title', 'Create account')
@section('content')
<section class="auth-panel p-4 p-md-5">
    <a class="brand-mark text-decoration-none" href="{{ route('login') }}">MailGauge</a>
    <p class="eyebrow mt-4 mb-2">Start with a clear signal</p>
    <h1 class="page-title h2 mb-4">Create your workspace</h1>
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('register.store') }}">
        @csrf
        <div class="mb-3"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="{{ old('name') }}" autocomplete="name" required></div>
        <div class="mb-3"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></div>
        <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" id="password" name="password" type="password" autocomplete="new-password" minlength="10" required><div class="form-text">Use at least 10 characters, including uppercase, lowercase, and a number.</div></div>
        <div class="mb-4"><label class="form-label" for="password_confirmation">Confirm password</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
        <button class="btn btn-primary w-100" type="submit">Create account</button>
    </form>
    <p class="small text-secondary text-center mt-4 mb-0">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
</section>
@endsection