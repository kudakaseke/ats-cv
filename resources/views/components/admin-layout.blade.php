<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Admin overview' }} · ATS CV Detector</title>
    <link rel="icon" href="{{ asset('favicon.svg').'?v=brand-20261119' }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-body">
    <div class="admin-shell" x-data="{ menuOpen: false }"
        @resize.window="if (menuOpen && !window.matchMedia('(max-width: 760px)').matches) $refs.mobileMenu.close()">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}"><x-logo-image /><span>SUPER ADMIN</span></a>
            @include('admin.partials.navigation')
            <div class="admin-sidebar-bottom"><span>Private operations</span><span class="admin-secure-dot">● Email-code protected</span></div>
        </aside>
        <dialog id="admin-mobile-navigation" class="admin-mobile-menu" aria-label="Admin menu" x-ref="mobileMenu"
            @close="menuOpen = false" @click.self="$refs.mobileMenu.close()">
            <div class="admin-mobile-menu-content" @click="if ($event.target.closest('a[href]')) $refs.mobileMenu.close()">
                <div class="admin-mobile-menu-header">
                    <a class="admin-brand" href="{{ route('admin.dashboard') }}"><x-logo-image /></a>
                    <button class="admin-menu-close" type="button" aria-label="Close admin menu" autofocus @click="$refs.mobileMenu.close()"><x-icon name="arrow-left" /></button>
                </div>
                @include('admin.partials.navigation')
            </div>
        </dialog>
        <main class="admin-main">
            <header class="admin-topbar">
                <div class="admin-topbar-heading">
                    <button class="admin-menu-toggle" type="button" aria-label="Open admin menu" aria-haspopup="dialog" aria-controls="admin-mobile-navigation"
                        aria-expanded="false" :aria-expanded="menuOpen.toString()" @click="$refs.mobileMenu.showModal(); menuOpen = true"><x-icon name="menu" /></button>
                    <div><span class="admin-kicker">ATS CV DETECTOR</span><span class="admin-top-title">Super Admin Dashboard</span></div>
                </div>
                <div class="admin-user-area"><span class="admin-private-pill">Private</span><span class="admin-user-name">{{ auth('admin')->user()->name }}</span>
                    <form method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="admin-signout">Sign out</button></form>
                </div>
            </header>
            @if(session('status'))<p class="admin-flash" role="status">{{ session('status') }}</p>@endif
            @if(session('billing_status'))<p class="admin-flash" role="status">{{ session('billing_status') }}</p>@endif
            @if($errors->any())<p class="admin-form-error" role="alert">{{ $errors->first() }}</p>@endif
            {{ $slot }}
            <footer class="admin-footer">Private administrator access · {{ now(config('app.timezone'))->format('d M Y H:i T') }}</footer>
        </main>
    </div>
</body>
</html>
