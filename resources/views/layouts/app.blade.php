<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Sistem Armada Operasional') — PT. Nusantara Logistik</title>
    <script src="https://cdn.tailwindcss.com/3.4.17"></script>
    <script src="https://unpkg.com/lucide@0.460.0/dist/umd/lucide.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', ui-monospace, monospace; }
    </style>
    @stack('head')
</head>
<body class="min-h-full flex flex-col text-slate-800 antialiased selection:bg-blue-100 selection:text-blue-900">
    @hasSection('fullpage')
        @yield('fullpage')
    @else
        <!-- Sticky Corporate Header -->
        <header class="sticky top-0 z-30 bg-slate-900/95 backdrop-blur border-b border-slate-800 text-white shadow-sm">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                @php
                    $homeUrl = route('login');
                    if (auth()->check()) {
                        $u = auth()->user();
                        if ($u->isAdmin()) {
                            $homeUrl = route('admin.dashboard');
                        } elseif ($u->isDivisionHead()) {
                            $homeUrl = route('division-head.approvals.index');
                        } elseif ($u->isDriver()) {
                            $homeUrl = route('driver.trips.index');
                        } else {
                            $homeUrl = route('employee.bookings.index');
                        }
                    }
                @endphp
                <a href="{{ $homeUrl }}" class="flex items-center gap-3 group">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-inner shadow-white/20">
                        <i data-lucide="truck" class="w-5 h-5 text-white"></i>
                    </div>
                    <div>
                        <span class="block font-bold text-sm sm:text-base tracking-tight leading-none group-hover:text-blue-200 transition">
                            PT. Nusantara Logistik
                        </span>
                        <span class="block text-[11px] text-slate-400 mt-0.5">
                            Multi-Branch Fleet Operations Portal
                        </span>
                    </div>
                </a>

                @auth
                @php
                    $user = auth()->user();
                    $initials = collect(explode(' ', $user->name))->map(fn($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                    $unreadCount = 0;
                    $recentNotifications = collect();
                    try {
                        $unreadCount = $user->unreadNotifications()->count();
                        $recentNotifications = $user->notifications()->latest()->limit(8)->get();
                    } catch (\Throwable $e) {
                        $unreadCount = 0;
                    }
                @endphp
                <div class="flex items-center gap-2.5 sm:gap-3.5">
                    <!-- Notification Bell Dropdown -->
                    <div class="relative" id="notifDropdownRoot">
                        <button type="button"
                                onclick="toggleNotifDropdown()"
                                class="relative inline-flex items-center justify-center w-9 h-9 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 transition-colors"
                                aria-label="Notifikasi">
                            <i data-lucide="bell" class="w-4 h-4"></i>
                            @if($unreadCount > 0)
                                <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-extrabold flex items-center justify-center">
                                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                                </span>
                            @endif
                        </button>

                        <div id="notifDropdownMenu"
                             class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white text-slate-800 rounded-2xl shadow-2xl border border-slate-200 overflow-hidden z-50">
                            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                <div>
                                    <p class="text-xs font-bold text-slate-900">Pusat Notifikasi</p>
                                    <p class="text-[11px] text-slate-500">{{ $unreadCount }} belum dibaca</p>
                                </div>
                                @if($unreadCount > 0)
                                    <form method="POST" action="{{ route('notifications.read-all') }}">
                                        @csrf
                                        <button type="submit" class="text-[11px] font-semibold text-blue-600 hover:text-blue-800">
                                            Tandai Semua Dibaca
                                        </button>
                                    </form>
                                @endif
                            </div>

                            <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                                @forelse($recentNotifications as $notif)
                                    <div class="px-4 py-3 {{ $notif->read_at === null ? 'bg-blue-50/50' : 'bg-white' }} hover:bg-slate-50 transition">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="space-y-0.5">
                                                <p class="text-xs font-bold text-slate-900">
                                                    {{ $notif->data['title'] ?? 'Pembaruan Status' }}
                                                </p>
                                                <p class="text-xs text-slate-600 leading-snug">
                                                    {{ $notif->data['message'] ?? '-' }}
                                                </p>
                                                <p class="text-[10px] text-slate-400">
                                                    {{ $notif->created_at?->diffForHumans() }}
                                                </p>
                                            </div>
                                            @if($notif->read_at === null)
                                                <form method="POST" action="{{ route('notifications.read', $notif->id) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                            title="Tandai dibaca"
                                                            class="w-2.5 h-2.5 rounded-full bg-blue-600 hover:bg-emerald-500 shrink-0 mt-1"></button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <div class="px-4 py-8 text-center text-xs text-slate-400">
                                        Belum ada notifikasi terbaru.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <!-- User & Branch Identity Pill -->
                    <div class="hidden sm:flex items-center gap-2.5 bg-slate-800/80 border border-slate-700/80 rounded-full pl-1.5 pr-3.5 py-1">
                        <div class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center uppercase">
                            {{ $initials }}
                        </div>
                        <div class="leading-tight">
                            <p class="text-xs font-semibold text-white">
                                {{ $user->name }}
                                @if($user->branch)
                                    <span class="font-mono text-[10px] text-slate-300">({{ $user->branch->code }})</span>
                                @endif
                            </p>
                            <p class="text-[10px] uppercase tracking-wider {{ $user->isAdmin() ? 'text-emerald-400' : ($user->isDivisionHead() ? 'text-amber-300' : ($user->isDriver() ? 'text-cyan-300' : 'text-blue-300')) }}">
                                {{ $user->roleLabel() }}
                            </p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-1.5 bg-slate-800 hover:bg-rose-600 border border-slate-700 hover:border-rose-500 text-slate-200 hover:text-white px-3 py-2 rounded-lg text-xs font-semibold transition-colors">
                            <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                            <span>Keluar</span>
                        </button>
                    </form>
                </div>
                @endauth
            </div>
        </header>

        <!-- Main Container -->
        <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">
            @if(session('success'))
                <div class="flex items-start gap-3 bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3.5 rounded-xl shadow-sm" role="alert">
                    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
                    <div class="flex-1 text-sm font-medium">{{ session('success') }}</div>
                    <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
            @endif

            @if($errors->any())
                <div class="flex items-start gap-3 bg-rose-50 border border-rose-200 text-rose-900 px-4 py-3.5 rounded-xl shadow-sm" role="alert">
                    <i data-lucide="alert-circle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
                    <div class="flex-1 text-sm">
                        <p class="font-semibold mb-1">Periksa kembali data yang dimasukkan:</p>
                        <ul class="list-disc pl-4 space-y-0.5 text-rose-800">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <button type="button" onclick="this.parentElement.remove()" class="text-rose-400 hover:text-rose-700">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
            @endif

            @yield('content')
        </main>

        <!-- Footer -->
        <footer class="border-t border-slate-200 bg-white mt-auto">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>&copy; {{ date('Y') }} PT. Nusantara Logistik. Sistem Peminjaman Kendaraan Operasional Multi-Cabang.</span>
                <span class="inline-flex items-center gap-1.5 text-slate-400">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    Multi-Branch &bull; Multi-Level Approval &bull; Anti-Double Booking Active
                </span>
            </div>
        </footer>
    @endif

    <script>
        function toggleNotifDropdown() {
            const menu = document.getElementById('notifDropdownMenu');
            if (menu) menu.classList.toggle('hidden');
        }

        document.addEventListener('click', function (e) {
            const root = document.getElementById('notifDropdownRoot');
            const menu = document.getElementById('notifDropdownMenu');
            if (root && menu && !root.contains(e.target)) {
                menu.classList.add('hidden');
            }
        });

        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) {
                window.lucide.createIcons();
            }
        });
    </script>
    @stack('scripts')
</body>
</html>
