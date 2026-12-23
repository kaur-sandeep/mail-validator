@extends('layouts.app')

@section('title', 'Choose a new password')
@section('content')
<section class="auth-panel p-4 p-md-5">
    <a class="brand-mark text-decoration-none" href="{{ route('login') }}">MailGauge</a>
    <p class="eyebrow mt-4 mb-2">Account recovery</p>
    <h1 class="page-title h2 mb-4">Choose a new password</h1>
    @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required></div>
        <div class="mb-3"><label class="form-label" for="password">New password</label><input class="form-control" id="password" name="password" type="password" autocomplete="new-password" required></div>
        <div class="mb-4"><label class="form-label" for="password_confirmation">Confirm password</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
        <button class="btn btn-primary w-100" type="submit">Update password</button>
    </form>
</section>
@endsection