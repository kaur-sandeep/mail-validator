<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'MailGauge') · MailGauge</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@auth
<div class="app-shell row g-0">
    <aside class="side-rail col-md-3 col-xl-2 p-3 p-lg-4">
        <a class="brand-mark text-decoration-none" href="{{ route('dashboard') }}">MailGauge</a>
        <div class="small text-white-50 mt-1">Email intelligence</div>
        <nav class="side-nav d-md-block mt-4">
            <a class="side-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">Overview</a>
            <a class="side-link {{ request()->routeIs('verifications.*') ? 'active' : '' }}" href="{{ route('verifications.create') }}">Verify an email</a>
            <a class="side-link {{ request()->routeIs('lists.index') ? 'active' : '' }}" href="{{ route('lists.index') }}">All lists</a>
            <a class="side-link {{ request()->routeIs('lists.create') ? 'active' : '' }}" href="{{ route('lists.create') }}">Upload a list</a>
            <a class="side-link {{ request()->routeIs('settings.api-keys') ? 'active' : '' }}" href="{{ route('settings.api-keys') }}">API keys</a>
            <a class="side-link {{ request()->routeIs('settings.suppressions*') ? 'active' : '' }}" href="{{ route('settings.suppressions') }}">Suppression list</a>
        </nav>
        <div class="d-none d-md-block border-top border-light border-opacity-25 mt-4 pt-3 small text-white-50">
            {{ auth()->user()->email }}
        </div>
    </aside>
    <main class="col-md-9 col-xl-10 p-3 p-md-4 p-xl-5">
        <div class="main-content mx-auto">
            <header class="d-flex align-items-center justify-content-between mb-4">
                <div class="small text-secondary">Workspace / @yield('section', 'Overview')</div>
                <div class="d-flex gap-2 align-items-center">
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('profile.edit') }}">Profile</a>
                    @if (auth()->user()->is_admin)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.index') }}">Admin</a>@endif
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Sign out</button></form>
                </div>
            </header>
            @yield('content')
        </div>
    </main>
</div>
@else
<main class="auth-wrap d-flex align-items-center justify-content-center py-5">
    @yield('content')
</main>
@endauth
</body>
</html>