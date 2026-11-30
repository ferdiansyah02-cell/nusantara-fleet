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
                <a href="{{ auth()->check() ? (auth()->user()->isAdmin() ? route('admin.dashboard') : route('employee.bookings.index')) : route('login') }}"
                   class="flex items-center gap-3 group">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-inner shadow-white/20">
                        <i data-lucide="truck" class="w-5 h-5 text-white"></i>
                    </div>
                    <div>
                        <span class="block font-bold text-sm sm:text-base tracking-tight leading-none group-hover:text-blue-200 transition">
                            PT. Nusantara Logistik
                        </span>
                        <span class="block text-[11px] text-slate-400 mt-0.5">
                            Fleet Operations &amp; Booking Portal
                        </span>
                    </div>
                </a>

                @auth
                @php
                    $user = auth()->user();
                    $initials = collect(explode(' ', $user->name))->map(fn($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                @endphp
                <div class="flex items-center gap-3 sm:gap-4">
                    <div class="hidden sm:flex items-center gap-2.5 bg-slate-800/80 border border-slate-700/80 rounded-full pl-1.5 pr-3.5 py-1">
                        <div class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center uppercase">
                            {{ $initials }}
                        </div>
                        <div class="leading-tight">
                            <p class="text-xs font-semibold text-white">{{ $user->name }}</p>
                            <p class="text-[10px] uppercase tracking-wider {{ $user->isAdmin() ? 'text-emerald-400' : 'text-blue-300' }}">
                                {{ $user->isAdmin() ? 'Administrator' : 'Karyawan' }}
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
                <span>&copy; {{ date('Y') }} PT. Nusantara Logistik. Sistem Peminjaman Kendaraan Operasional.</span>
                <span class="inline-flex items-center gap-1.5 text-slate-400">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    Real-Time Anti-Double Booking Active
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
