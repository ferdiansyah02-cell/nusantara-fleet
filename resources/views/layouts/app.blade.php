<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Sistem Armada Operasional') — PT. Nusantara Logistik</title>
    <link rel="stylesheet" href="/assets/app.css?v=4">
    <script src="https://unpkg.com/lucide@0.460.0/dist/umd/lucide.min.js" defer></script>
    <script src="/assets/app.js?v=4" defer></script>
    @stack('head')
</head>
<body>
    @hasSection('fullpage')
        @yield('fullpage')
    @else
        @php
            $user = auth()->user();
            $homeUrl = $user ? $user->portalRoute() : route('login');
            $unreadCount = 0;
            $recentNotifications = collect();
            $initials = '';

            if ($user) {
                $user->loadMissing('branch:id,code,name');
                $initials = collect(explode(' ', trim($user->name)))
                    ->filter()
                    ->map(fn ($p) => mb_substr($p, 0, 1))
                    ->take(2)
                    ->implode('');

                try {
                    // Ambil maksimal 10 notifikasi terbaru dalam 1 query ringan;
                    // hitung ulang total unread apabila hasil penuh (10 baris) karena masih mungkin ada unread lebih lama.
                    $recentNotifications = $user->notifications()
                        ->select(['id', 'data', 'read_at', 'created_at'])
                        ->latest()
                        ->limit(10)
                        ->get();
                    $unreadInBatch = $recentNotifications->whereNull('read_at')->count();
                    $unreadCount = $recentNotifications->count() === 10
                        ? $user->unreadNotifications()->count()
                        : $unreadInBatch;
                } catch (\Throwable) {
                    $unreadCount = 0;
                }
            }
        @endphp

        <!-- Sticky Clean Corporate Header -->
        <header class="app-header">
            <div class="container">
                <div class="row gap-12" style="min-width:0">
                    <a href="{{ $homeUrl }}" class="brand">
                        <span class="brand__mark" aria-hidden="true">
                            <i data-lucide="truck" class="ic"></i>
                        </span>
                        <span style="min-width:0">
                            <span class="brand__name">PT. Nusantara Logistik</span>
                            <span class="brand__sub">Fleet Operations Portal</span>
                        </span>
                    </a>

                    @auth
                    <nav class="header-nav" aria-label="Navigasi Portal">
                        @if($user->isAdmin())
                            <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                                <i data-lucide="layout-dashboard" class="ic ic-sm"></i>
                                Dashboard
                            </a>
                        @elseif($user->isDivisionHead())
                            <a href="{{ route('division-head.approvals.index') }}" class="{{ request()->routeIs('division-head.*') ? 'is-active' : '' }}">
                                <i data-lucide="shield-check" class="ic ic-sm"></i>
                                Persetujuan Divisi
                            </a>
                        @elseif($user->isDriver())
                            <a href="{{ route('driver.trips.index') }}" class="{{ request()->routeIs('driver.*') ? 'is-active' : '' }}">
                                <i data-lucide="compass" class="ic ic-sm"></i>
                                Jadwal Perjalanan
                            </a>
                        @else
                            <a href="{{ route('employee.bookings.index') }}" class="{{ request()->routeIs('employee.*') ? 'is-active' : '' }}">
                                <i data-lucide="calendar-check" class="ic ic-sm"></i>
                                Peminjaman Armada
                            </a>
                        @endif
                    </nav>
                    @endauth
                </div>

                @auth
                <div class="header-actions">
                    <!-- Notification Bell Dropdown -->
                    <div class="dropdown">
                        <button type="button"
                                class="icon-btn"
                                data-dropdown-toggle
                                aria-expanded="false"
                                aria-label="Notifikasi">
                            <i data-lucide="bell" class="ic"></i>
                            @if($unreadCount > 0)
                                <span class="dot-count">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>
                            @endif
                        </button>

                        <div class="dropdown__menu notif-menu">
                            <div class="dropdown__head row between">
                                <div>
                                    <p class="sm strong">Pusat Notifikasi</p>
                                    <p class="xs muted">{{ $unreadCount }} belum dibaca</p>
                                </div>
                                @if($unreadCount > 0)
                                    <form method="POST" action="{{ route('notifications.read-all') }}">
                                        @csrf
                                        <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--primary)">
                                            Tandai Semua
                                        </button>
                                    </form>
                                @endif
                            </div>

                            <div class="notif-list">
                                @forelse($recentNotifications->take(8) as $notif)
                                    <div class="notif-item {{ $notif->read_at === null ? 'is-unread' : '' }}">
                                        <span class="notif-item__dot {{ $notif->read_at === null ? '' : 'is-read' }}"></span>
                                        <div class="grow">
                                            <p class="xs strong">{{ $notif->data['title'] ?? 'Pembaruan Status' }}</p>
                                            <p class="xs muted mt-4" style="line-height:1.4">{{ $notif->data['message'] ?? '-' }}</p>
                                            <p class="xs subtle mt-4">{{ $notif->created_at?->diffForHumans() }}</p>
                                        </div>
                                        @if($notif->read_at === null)
                                            <form method="POST" action="{{ route('notifications.read', $notif->id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-ghost btn-xs"
                                                        title="Tandai dibaca"
                                                        aria-label="Tandai dibaca">
                                                    <i data-lucide="check" class="ic ic-xs"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @empty
                                    <div class="empty" style="padding:28px 16px">
                                        <p class="xs muted">Belum ada notifikasi terbaru.</p>
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <!-- User Account Dropdown -->
                    <div class="dropdown">
                        <button type="button"
                                class="user-chip"
                                data-dropdown-toggle
                                aria-expanded="false"
                                aria-label="Menu akun">
                            <span class="avatar">{{ $initials }}</span>
                            <span class="user-chip__text" style="text-align:left">
                                <span class="user-chip__name" style="display:block">
                                    {{ $user->name }}
                                </span>
                                <span class="user-chip__role" style="display:block">
                                    {{ $user->roleLabel() }}@if($user->branch) &bull; {{ $user->branch->code }}@endif
                                </span>
                            </span>
                            <i data-lucide="chevron-down" class="ic ic-xs muted hide-mobile"></i>
                        </button>

                        <div class="dropdown__menu">
                            <div class="dropdown__head">
                                <p class="sm strong truncate">{{ $user->name }}</p>
                                <p class="xs muted truncate">{{ $user->email }}</p>
                                <div class="row wrap mt-8" style="gap:6px">
                                    <span class="badge badge-plain {{ $user->isAdmin() ? 'badge-indigo' : ($user->isDivisionHead() ? 'badge-amber' : ($user->isDriver() ? 'badge-cyan' : 'badge-blue')) }}">
                                        {{ $user->roleLabel() }}
                                    </span>
                                    @if($user->branch)
                                        <span class="badge badge-plain badge-gray">{{ $user->branch->code }}</span>
                                    @endif
                                </div>
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown__item dropdown__item--danger" data-no-loading>
                                    <i data-lucide="log-out" class="ic ic-sm"></i>
                                    <span>Keluar dari Sistem</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                @endauth
            </div>
        </header>

        <!-- Main Workspace -->
        <main class="app-main">
            <div class="container">
                @if(session('success') || $errors->any())
                <div class="flash-stack">
                    @if(session('success'))
                        <div class="alert alert-success" role="alert" data-autodismiss="6000">
                            <i data-lucide="check-circle-2" class="ic"></i>
                            <div class="alert__body">
                                <p class="alert__title">{{ session('success') }}</p>
                            </div>
                            <button type="button" class="alert__close" data-dismiss aria-label="Tutup">
                                <i data-lucide="x" class="ic ic-sm"></i>
                            </button>
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="alert alert-error" role="alert">
                            <i data-lucide="alert-circle" class="ic"></i>
                            <div class="alert__body">
                                <p class="alert__title">Periksa kembali data yang dimasukkan:</p>
                                <ul>
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <button type="button" class="alert__close" data-dismiss aria-label="Tutup">
                                <i data-lucide="x" class="ic ic-sm"></i>
                            </button>
                        </div>
                    @endif
                </div>
                @endif

                @yield('content')
            </div>
        </main>

        <!-- Minimal Footer -->
        <footer class="app-footer">
            <div class="container">
                <span>&copy; {{ date('Y') }} PT. Nusantara Logistik &mdash; Sistem Manajemen Armada Operasional</span>
                <span class="row" style="gap:6px">
                    <span style="width:7px;height:7px;border-radius:999px;background:var(--green-solid);display:inline-block"></span>
                    Multi-Cabang &bull; Persetujuan Berjenjang &bull; Anti-Double Booking
                </span>
            </div>
        </footer>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) {
                window.lucide.createIcons();
            }
        });
    </script>
    @stack('scripts')
</body>
</html>
