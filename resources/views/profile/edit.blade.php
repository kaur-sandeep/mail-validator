@extends('layouts.app')

@section('title', 'Profile')
@section('section', 'Profile')
@section('content')
<div class="mb-4"><p class="eyebrow mb-2">Account</p><h1 class="page-title h2 mb-1">Profile</h1><p class="text-secondary mb-0">Update your account details and password.</p></div>
@if (session('status')) <div class="alert alert-success">{{ session('status') }}</div> @endif
@if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
<section class="content-panel p-3 p-md-4" style="max-width: 720px">
    <form method="POST" action="{{ route('profile.update') }}">
        @csrf @method('PATCH')
        <div class="mb-3"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" value="{{ old('name', $user->name) }}" required></div>
        <div class="mb-4"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required></div>
        <hr>
        <h2 class="h6">Change password</h2>
        <div class="mb-3"><label class="form-label" for="current_password">Current password</label><input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password"></div>
        <div class="mb-3"><label class="form-label" for="password">New password</label><input class="form-control" id="password" name="password" type="password" autocomplete="new-password"></div>
        <div class="mb-4"><label class="form-label" for="password_confirmation">Confirm new password</label><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password"></div>
        <button class="btn btn-primary" type="submit">Save changes</button>
    </form>
</section>
@endsection