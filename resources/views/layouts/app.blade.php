<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') — GHP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="shell">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <strong>GHP</strong>
                <span>Benefit Fund</span>
            </div>
            @php $navUser = auth()->user(); @endphp
            <nav class="sidebar-nav" aria-label="Main navigation">
                <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Dashboard</a>

                @if ($navUser->hasAnyRole(['administrator', 'claims_staff', 'finance_staff', 'records_staff']))
                    <span class="nav-group-label">Members &amp; Claims</span>
                    <a href="{{ route('members.index') }}" title="Find members, open profiles, file and review claims, record payments" @if (request()->routeIs('members.*')) aria-current="page" @endif class="{{ request()->routeIs('members.*') ? 'active' : '' }}">Members</a>
                @endif
                @if ($navUser->hasAnyRole(['administrator', 'records_staff']))
                    <a href="{{ route('organization.index') }}" title="Add and edit divisions and departments" @if (request()->routeIs('organization.*')) aria-current="page" @endif class="{{ request()->routeIs('organization.*') ? 'active' : '' }}">Departments &amp; Divisions</a>
                @endif

                @if ($navUser->hasAnyRole(['administrator', 'claims_staff', 'finance_staff', 'records_staff', 'viewer_management']))
                    <span class="nav-group-label">Reports</span>
                    <a href="{{ route('reports.index') }}" title="Annual GHP and reimbursement reports" @if (request()->routeIs('reports.*')) aria-current="page" @endif class="{{ request()->routeIs('reports.*') ? 'active' : '' }}">Reports</a>
                @endif

                @if ($navUser->isAdmin())
                    <span class="nav-group-label">Administration</span>
                    <a href="{{ route('users.index') }}" title="Add staff accounts and assign roles" @if (request()->routeIs('users.*')) aria-current="page" @endif class="{{ request()->routeIs('users.*') ? 'active' : '' }}">Users</a>
                    <a href="{{ route('activity.index') }}" title="See who changed what, and when" @if (request()->routeIs('activity.*')) aria-current="page" @endif class="{{ request()->routeIs('activity.*') ? 'active' : '' }}">Activity Log</a>
                    <a href="{{ route('data-quality.index') }}" title="Find records with missing or suspicious data" @if (request()->routeIs('data-quality.*')) aria-current="page" @endif class="{{ request()->routeIs('data-quality.*') ? 'active' : '' }}">Data Quality</a>
                @endif
            </nav>
            <div class="sidebar-foot">
                Group Hospitalization Plan<br>internal system
            </div>
        </aside>

        <div class="main">
            <header class="topbar">
                <h1>@yield('title', 'Dashboard')</h1>
                <div class="topbar-user">
                    @php
                        $initials = mb_strtoupper(collect(preg_split('/\s+/', trim((string) $navUser->name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode(''));
                    @endphp
                    <details class="user-menu" id="user-menu">
                        <summary class="user-menu-trigger" aria-label="Account menu for {{ $navUser->name }}">
                            @if ($navUser->profile_photo_path)
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($navUser->profile_photo_path) }}" alt="" class="topbar-avatar">
                            @else
                                <span class="topbar-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : '?' }}</span>
                            @endif
                            <span class="user-menu-text">
                                <span class="user-menu-name">{{ $navUser->name }}</span>
                                <span class="user-menu-role">{{ $navUser->roleLabel() }}</span>
                            </span>
                            <span class="user-menu-caret" aria-hidden="true"></span>
                        </summary>
                        <div class="user-menu-panel">
                            <div class="user-menu-head">
                                <strong>{{ $navUser->name }}</strong>
                                <span>{{ $navUser->roleLabel() }}</span>
                                <span class="user-menu-email">{{ $navUser->email }}</span>
                            </div>
                            <a href="{{ route('profile.edit') }}" class="user-menu-item" title="Change your name, photo or password" @if (request()->routeIs('profile.*')) aria-current="page" @endif>My Profile</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="user-menu-item">Log out</button>
                            </form>
                        </div>
                    </details>
                </div>
            </header>

            <main class="content" id="main-content">
                @if (session('status'))
                    <div class="status-banner" role="status">{{ session('status') }}</div>
                @endif
                @if (session('error'))
                    <div class="status-banner is-error" role="alert">{{ session('error') }}</div>
                @endif
                @if (session('warning'))
                    <div class="status-banner is-warning" role="alert">{{ session('warning') }}</div>
                @endif
                {{-- Workflow actions (submit / review / approve / reject / queue for payment)
                     report a blocked action through an error keyed 'status'. Without this,
                     the user would click a button and see nothing happen. --}}
                @if ($errors->has('status'))
                    <div class="status-banner is-error" role="alert">{{ $errors->first('status') }}</div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
    <script>
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-loading-state')) return;
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            var button = event.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
            if (!button || button.disabled) return;

            form.dataset.submitting = 'true';
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.textContent = form.dataset.loadingText || 'Submitting...';
        });

        // Close "More" action menus when clicking elsewhere, choosing an item, or pressing Escape.
        document.addEventListener('click', function (e) {
            document.querySelectorAll('details.more-menu[open]').forEach(function (menu) {
                var choseItem = e.target.closest && e.target.closest('.menu-item') && !e.target.closest('button[type="submit"]');
                if (!menu.contains(e.target) || choseItem) menu.removeAttribute('open');
            });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            document.querySelectorAll('details.more-menu[open]').forEach(function (menu) {
                menu.removeAttribute('open');
                menu.querySelector('summary').focus();
            });
        });

        // Close the account menu when clicking elsewhere or pressing Escape.
        (function () {
            var menu = document.getElementById('user-menu');
            if (!menu) return;
            document.addEventListener('click', function (e) {
                if (menu.open && !menu.contains(e.target)) menu.removeAttribute('open');
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && menu.open) {
                    menu.removeAttribute('open');
                    menu.querySelector('summary').focus();
                }
            });
        })();
    </script>
</body>
</html>
