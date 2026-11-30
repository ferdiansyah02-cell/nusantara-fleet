@extends('layouts.app')

@section('title', 'Masuk Sistem Armada')

@section('fullpage')
<div class="min-h-screen grid grid-cols-1 lg:grid-cols-12">
    <!-- Left Brand Hero Panel -->
    <div class="hidden lg:flex lg:col-span-6 xl:col-span-7 relative bg-slate-900 text-white flex-col justify-between p-12 overflow-hidden">
        <div class="absolute inset-0 bg-gradient-to-br from-slate-900 via-blue-950 to-slate-900"></div>
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-blue-600/20 rounded-full blur-3xl"></div>
        <div class="absolute -bottom-24 -left-24 w-96 h-96 bg-indigo-600/20 rounded-full blur-3xl"></div>

        <div class="relative z-10 flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center shadow-lg shadow-blue-500/30">
                <i data-lucide="truck" class="w-6 h-6 text-white"></i>
            </div>
            <div>
                <p class="font-bold text-lg tracking-tight">PT. Nusantara Logistik</p>
                <p class="text-xs text-blue-200/80">Corporate Fleet Management System</p>
            </div>
        </div>

        <div class="relative z-10 max-w-xl space-y-6">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/15 border border-blue-400/30 text-blue-200 text-xs font-medium">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                12 Unit Operasional Terintegrasi Real-Time
            </div>
            <h1 class="text-4xl font-extrabold tracking-tight leading-tight">
                Kelola peminjaman armada tanpa bentrok jadwal.
            </h1>
            <p class="text-slate-300 text-sm leading-relaxed">
                Platform terpadu bagi karyawan dan administrator untuk memantau ketersediaan mobil dinas dan van logistik secara langsung, mencatat kilometer pengembalian, serta memonitor utilisasi armada per divisi.
            </p>

            <div class="grid grid-cols-3 gap-4 pt-2">
                <div class="bg-white/5 border border-white/10 rounded-xl p-4 backdrop-blur-sm">
                    <i data-lucide="shield-check" class="w-5 h-5 text-emerald-400 mb-2"></i>
                    <p class="text-xs font-semibold text-white">Anti Double Booking</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Row locking &amp; cek overlap otomatis</p>
                </div>
                <div class="bg-white/5 border border-white/10 rounded-xl p-4 backdrop-blur-sm">
                    <i data-lucide="gauge" class="w-5 h-5 text-blue-400 mb-2"></i>
                    <p class="text-xs font-semibold text-white">Audit Odometer</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Catat KM &amp; kondisi fisik kembali</p>
                </div>
                <div class="bg-white/5 border border-white/10 rounded-xl p-4 backdrop-blur-sm">
                    <i data-lucide="bar-chart-3" class="w-5 h-5 text-indigo-400 mb-2"></i>
                    <p class="text-xs font-semibold text-white">Laporan Utilisasi</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Agregasi divisi &amp; ekspor CSV</p>
                </div>
            </div>
        </div>

        <div class="relative z-10 text-xs text-slate-400">
            &copy; {{ date('Y') }} PT. Nusantara Logistik &bull; Standar Uji Kompetensi SKKNI Analis Program
        </div>
    </div>

    <!-- Right Login Form Panel -->
    <div class="lg:col-span-6 xl:col-span-5 flex items-center justify-center p-6 sm:p-10 bg-slate-50">
        <div class="w-full max-w-md space-y-6">
            <div class="lg:hidden flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white">
                    <i data-lucide="truck" class="w-5 h-5"></i>
                </div>
                <div>
                    <p class="font-bold text-slate-900">PT. Nusantara Logistik</p>
                    <p class="text-xs text-slate-500">Sistem Armada Operasional</p>
                </div>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-200/90 p-7 sm:p-8 space-y-6">
                <div>
                    <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Masuk ke Portal</h2>
                    <p class="text-sm text-slate-500 mt-1">Gunakan email perusahaan Anda untuk mengakses sistem.</p>
                </div>

                @if($errors->any())
                    <div class="flex items-start gap-2.5 bg-rose-50 border border-rose-200 text-rose-800 px-3.5 py-3 rounded-xl text-xs font-medium">
                        <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 shrink-0 mt-0.5"></i>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="emailInput" class="block text-xs font-semibold text-slate-700 mb-1.5">Email Perusahaan</label>
                        <div class="relative">
                            <i data-lucide="mail" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                            <input id="emailInput" type="email" name="email" value="{{ old('email') }}" required autofocus
                                   class="w-full pl-10 pr-3.5 py-2.5 border border-slate-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                                   placeholder="nama@nusantaralogistik.co.id">
                        </div>
                    </div>

                    <div>
                        <label for="passwordInput" class="block text-xs font-semibold text-slate-700 mb-1.5">Kata Sandi</label>
                        <div class="relative">
                            <i data-lucide="lock" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                            <input id="passwordInput" type="password" name="password" required
                                   class="w-full pl-10 pr-10 py-2.5 border border-slate-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition"
                                   placeholder="Masukkan kata sandi">
                            <button type="button" id="togglePasswordBtn"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                    aria-label="Tampilkan kata sandi">
                                <i data-lucide="eye" class="w-4 h-4"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 bg-slate-900 hover:bg-blue-700 text-white py-2.5 px-4 rounded-xl text-sm font-semibold shadow-sm transition-colors">
                        <span>Masuk Sekarang</span>
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </button>
                </form>

                <!-- Quick-Fill Demo Credentials -->
                <div class="pt-5 border-t border-slate-100 space-y-2.5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Isi Cepat Akun Demo</p>
                    <div class="grid grid-cols-2 gap-2.5">
                        <button type="button"
                                onclick="fillDemo('admin@nusantaralogistik.co.id', 'password123')"
                                class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 hover:border-blue-400 hover:bg-blue-50/50 text-left transition">
                            <span class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                                <i data-lucide="shield" class="w-3.5 h-3.5"></i>
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-800 truncate">Admin</p>
                                <p class="text-[10px] text-slate-500 truncate">Budi Santoso</p>
                            </div>
                        </button>
                        <button type="button"
                                onclick="fillDemo('rina.wijaya@nusantaralogistik.co.id', 'password123')"
                                class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 hover:border-blue-400 hover:bg-blue-50/50 text-left transition">
                            <span class="w-7 h-7 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                                <i data-lucide="user" class="w-3.5 h-3.5"></i>
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-800 truncate">Karyawan</p>
                                <p class="text-[10px] text-slate-500 truncate">Rina Wijaya</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function fillDemo(email, password) {
        document.getElementById('emailInput').value = email;
        document.getElementById('passwordInput').value = password;
    }

    document.getElementById('togglePasswordBtn')?.addEventListener('click', function () {
        const input = document.getElementById('passwordInput');
        input.type = input.type === 'password' ? 'text' : 'password';
    });
</script>
@endpush
