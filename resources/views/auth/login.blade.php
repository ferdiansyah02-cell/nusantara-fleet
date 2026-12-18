@extends('layouts.app')

@section('title', 'Masuk Sistem Armada')

@section('fullpage')
<div class="auth">
    <!-- Left Executive Brand Panel -->
    <aside class="auth__aside">
        <div class="brand">
            <span class="brand__mark" aria-hidden="true">
                <i data-lucide="truck" class="ic"></i>
            </span>
            <span>
                <span class="brand__name" style="color:#fff">PT. Nusantara Logistik</span>
                <span class="brand__sub">Enterprise Fleet Management System</span>
            </span>
        </div>

        <div>
            <span class="badge badge-plain" style="background:rgba(255,255,255,.1);color:#c7d2fe;border-color:rgba(255,255,255,.16);margin-bottom:16px">
                5 Cabang Nasional &bull; Persetujuan Berjenjang &bull; Driver Pool
            </span>
            <h1 class="auth__headline">
                Operasional armada lintas cabang yang tertib, cepat, dan terukur.
            </h1>
            <p class="auth__lead">
                Platform terpadu untuk penjadwalan bebas bentrok kendaraan &amp; pengemudi, persetujuan berjenjang Kepala Divisi, pemantauan servis preventif odometer, serta analitik Cost per KM.
            </p>

            <div class="auth__features">
                <div class="auth__feature">
                    <i data-lucide="git-branch" class="ic" style="color:#34d399"></i>
                    <strong>Multi-Cabang</strong>
                    <span>Scoping 5 cabang &amp; approval 2 tahap</span>
                </div>
                <div class="auth__feature">
                    <i data-lucide="wrench" class="ic" style="color:#fbbf24"></i>
                    <strong>Servis Preventif</strong>
                    <span>Alert odometer &amp; jatuh tempo STNK/KIR</span>
                </div>
                <div class="auth__feature">
                    <i data-lucide="bar-chart-3" class="ic" style="color:#818cf8"></i>
                    <strong>Cost per KM</strong>
                    <span>Analitik biaya &amp; rekomendasi unit</span>
                </div>
            </div>
        </div>

        <p class="xs" style="color:#94a3b8">
            &copy; {{ date('Y') }} PT. Nusantara Logistik &bull; Jakarta &bull; Bandung &bull; Surabaya &bull; Semarang &bull; Medan
        </p>
    </aside>

    <!-- Right Clean Login Form -->
    <main class="auth__main">
        <div class="auth__panel stack">
            <div class="show-mobile">
                <div class="brand">
                    <span class="brand__mark" aria-hidden="true">
                        <i data-lucide="truck" class="ic"></i>
                    </span>
                    <span>
                        <span class="brand__name">PT. Nusantara Logistik</span>
                        <span class="brand__sub" style="display:block">Sistem Armada Operasional</span>
                    </span>
                </div>
            </div>

            <div class="auth__card stack">
                <div>
                    <h2 class="page-title" style="font-size:20px">Masuk ke Portal</h2>
                    <p class="xs muted mt-4">Gunakan akun email perusahaan untuk mengakses portal sesuai peran Anda.</p>
                </div>

                @if($errors->any())
                    <div class="alert alert-error" role="alert">
                        <i data-lucide="alert-circle" class="ic ic-sm"></i>
                        <div class="alert__body">{{ $errors->first() }}</div>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" class="stack">
                    @csrf
                    <div class="field">
                        <label for="emailInput" class="label">Email Perusahaan</label>
                        <div class="input-icon">
                            <i data-lucide="mail" class="ic ic-sm"></i>
                            <input id="emailInput" type="email" name="email" value="{{ old('email') }}" required autofocus
                                   autocomplete="username"
                                   class="input" placeholder="nama@nusantaralogistik.co.id">
                        </div>
                    </div>

                    <div class="field">
                        <label for="passwordInput" class="label">Kata Sandi</label>
                        <div class="input-icon">
                            <i data-lucide="lock" class="ic ic-sm"></i>
                            <input id="passwordInput" type="password" name="password" required
                                   autocomplete="current-password"
                                   class="input" style="padding-right:38px" placeholder="Masukkan kata sandi">
                            <button type="button" id="togglePasswordBtn" class="input-icon__action" aria-label="Tampilkan kata sandi" aria-pressed="false">
                                <i data-lucide="eye" class="ic ic-sm"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-block">
                        <span>Masuk Sekarang</span>
                        <i data-lucide="arrow-right" class="ic ic-sm"></i>
                    </button>
                </form>

                <hr class="divider">

                <!-- Quick-Fill Demo Accounts -->
                <div class="stack-sm">
                    <div class="row between">
                        <p class="xs strong muted" style="text-transform:uppercase;letter-spacing:.04em">Isi Cepat Akun Demo</p>
                        <span class="mono xs muted">password123</span>
                    </div>
                    <div class="demo-grid">
                        <button type="button" class="demo-btn" data-demo-email="superadmin@nusantaralogistik.co.id" data-demo-password="password123">
                            <span class="demo-btn__icon tone-indigo"><i data-lucide="globe" class="ic ic-sm"></i></span>
                            <span style="min-width:0">
                                <span class="demo-btn__title truncate" style="display:block">Super Admin</span>
                                <span class="demo-btn__sub truncate" style="display:block">Lintas 5 Cabang</span>
                            </span>
                        </button>
                        <button type="button" class="demo-btn" data-demo-email="admin@nusantaralogistik.co.id" data-demo-password="password123">
                            <span class="demo-btn__icon tone-green"><i data-lucide="shield" class="ic ic-sm"></i></span>
                            <span style="min-width:0">
                                <span class="demo-btn__title truncate" style="display:block">Admin JKT</span>
                                <span class="demo-btn__sub truncate" style="display:block">Budi Santoso</span>
                            </span>
                        </button>
                        <button type="button" class="demo-btn" data-demo-email="kadiv.ops@nusantaralogistik.co.id" data-demo-password="password123">
                            <span class="demo-btn__icon tone-amber"><i data-lucide="user-check" class="ic ic-sm"></i></span>
                            <span style="min-width:0">
                                <span class="demo-btn__title truncate" style="display:block">Kepala Divisi</span>
                                <span class="demo-btn__sub truncate" style="display:block">Kadiv Operasional</span>
                            </span>
                        </button>
                        <button type="button" class="demo-btn" data-demo-email="driver.jkt@nusantaralogistik.co.id" data-demo-password="password123">
                            <span class="demo-btn__icon tone-cyan"><i data-lucide="compass" class="ic ic-sm"></i></span>
                            <span style="min-width:0">
                                <span class="demo-btn__title truncate" style="display:block">Pengemudi</span>
                                <span class="demo-btn__sub truncate" style="display:block">Slamet Riyadi</span>
                            </span>
                        </button>
                        <button type="button" class="demo-btn span-full" data-demo-email="rina.wijaya@nusantaralogistik.co.id" data-demo-password="password123">
                            <span class="demo-btn__icon tone-blue"><i data-lucide="user" class="ic ic-sm"></i></span>
                            <span style="min-width:0">
                                <span class="demo-btn__title truncate" style="display:block">Karyawan Pemohon (Cabang Jakarta)</span>
                                <span class="demo-btn__sub truncate" style="display:block">Rina Wijaya &mdash; Divisi Operasional &amp; Logistik</span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.nodeType === 1 && e.target.closest ? e.target.closest('[data-demo-email]') : null;
        if (!btn) return;
        document.getElementById('emailInput').value = btn.dataset.demoEmail || '';
        document.getElementById('passwordInput').value = btn.dataset.demoPassword || '';
        document.querySelectorAll('.demo-btn').forEach(function (b) { b.classList.remove('is-picked'); });
        btn.classList.add('is-picked');
        document.getElementById('emailInput').focus();
    });

    document.getElementById('togglePasswordBtn')?.addEventListener('click', function () {
        var input = document.getElementById('passwordInput');
        var reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        this.setAttribute('aria-pressed', String(reveal));
        this.setAttribute('aria-label', reveal ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
</script>
@endpush
