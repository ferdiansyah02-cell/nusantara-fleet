@extends('layouts.app')

@section('title', 'Dashboard Administrator Armada')

@section('content')
@php
    $currentUser       = auth()->user();
    $totalVehicles     = $vehicles->count();
    $availableVehicles = $vehicles->where('status', 'available')->count();
    $actionablePending = $bookingStats['actionable_pending'] ?? 0;
    $headPending       = $bookingStats['head_pending'] ?? 0;
    $approvedBookings  = $bookingStats['approved'] ?? 0;
    $totalBookings     = $bookingStats['total'] ?? $bookings->count();
    $avgUtilization    = $utilizationReport->count() > 0
        ? round($utilizationReport->avg('utilization_percent'), 2)
        : 0;
    $alertCount        = $maintenanceAlerts->count();
    $activeBranchName  = $selectedBranchId
        ? ($branches->firstWhere('id', $selectedBranchId)?->name ?? 'Cabang')
        : 'Semua Cabang';
    $isVehicleFormOld  = old('_form') === 'create_vehicle';
    $isDriverFormOld   = old('_form') === 'create_driver';
    $initialTab        = ($isVehicleFormOld || $isDriverFormOld)
        ? 'vehicles'
        : ($activeTab ?? 'bookings');
@endphp

<!-- Top Header, Branch Scope & Period Filter -->
<div class="page-head">
    <div>
        <div class="page-head__eyebrow">
            @if($currentUser->isSuperAdmin())
                <span class="badge badge-plain badge-indigo">Super Admin &bull; {{ $activeBranchName }}</span>
            @elseif($currentUser->branch)
                <span class="badge badge-plain badge-green">{{ $currentUser->branch->code }} &mdash; {{ $currentUser->branch->name }}</span>
            @endif
        </div>
        <h1 class="page-title">Dashboard Administrator Armada</h1>
        <p class="page-sub">
            Monitoring persetujuan berjenjang, perawatan preventif odometer, Cost per KM, utilisasi, dan master armada.
        </p>
    </div>

    <div class="page-actions">
        <form method="GET" action="{{ route('admin.dashboard') }}" class="row wrap" id="adminFilterForm">
            <input type="hidden" name="tab" id="adminFilterTabInput" value="{{ $initialTab !== 'bookings' ? $initialTab : '' }}" @disabled($initialTab === 'bookings')>
            @if($currentUser->isSuperAdmin())
                <select name="branch_id" class="select select-sm" style="width:auto;min-width:190px" aria-label="Filter cabang">
                    <option value="">Semua Cabang (Nasional)</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($selectedBranchId === $branch->id)>
                            {{ $branch->code }} — {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
            @endif

            <input type="month" name="month" value="{{ $selectedMonth }}" class="input input-sm" style="width:auto" aria-label="Pilih bulan">

            <button type="submit" class="btn btn-dark btn-sm">
                <i data-lucide="filter" class="ic ic-xs"></i>
                Filter
            </button>

            <a href="{{ route('admin.reports.export', array_filter(['month' => $selectedMonth, 'branch_id' => $selectedBranchId])) }}"
               data-no-progress
               data-no-prefetch
               class="btn btn-success btn-sm">
                <i data-lucide="download" class="ic ic-xs"></i>
                Ekspor CSV
            </a>
        </form>
    </div>
</div>

<!-- 4 Executive KPI Cards -->
<section class="kpi-grid">
    <div class="kpi">
        <div>
            <p class="kpi__label">Total Armada</p>
            <p class="kpi__value">{{ $totalVehicles }}</p>
            <p class="kpi__meta text-green">{{ $availableVehicles }} unit siap operasi</p>
        </div>
        <span class="kpi__icon tone-blue"><i data-lucide="car" class="ic"></i></span>
    </div>

    <div class="kpi">
        <div>
            <p class="kpi__label">Perlu Persetujuan Admin</p>
            <p class="kpi__value {{ $actionablePending > 0 ? 'text-amber' : '' }}">{{ $actionablePending }}</p>
            <p class="kpi__meta">{{ $headPending }} menunggu Kadiv</p>
        </div>
        <span class="kpi__icon tone-amber"><i data-lucide="clock" class="ic"></i></span>
    </div>

    <div class="kpi">
        <div>
            <p class="kpi__label">Peringatan Servis &amp; Dokumen</p>
            <p class="kpi__value {{ $alertCount > 0 ? 'text-red' : 'text-green' }}">{{ $alertCount }}</p>
            <p class="kpi__meta">{{ $approvedBookings }} unit sedang bertugas</p>
        </div>
        <span class="kpi__icon {{ $alertCount > 0 ? 'tone-red' : 'tone-green' }}"><i data-lucide="wrench" class="ic"></i></span>
    </div>

    <div class="kpi">
        <div>
            <p class="kpi__label">Utilisasi ({{ $selectedMonth }})</p>
            <p class="kpi__value">{{ $avgUtilization }}%</p>
            <p class="kpi__meta">Rata-rata dari 220 jam/unit</p>
        </div>
        <span class="kpi__icon tone-green"><i data-lucide="trending-up" class="ic"></i></span>
    </div>
</section>

<!-- Collapsible Preventive Maintenance & Document Expiry Alert Panel -->
@if($maintenanceAlerts->isNotEmpty())
<section id="adminAlertsPanel" class="alert-panel" data-collapsible>
    <div class="alert-panel__head" data-collapse-toggle>
        <div class="row gap-12">
            <span class="kpi__icon tone-amber"><i data-lucide="shield-alert" class="ic"></i></span>
            <div>
                <h2 class="sm bold">Peringatan Perawatan &amp; Dokumen Armada ({{ $alertCount }} Unit)</h2>
                <p class="xs muted">Unit melewati interval servis odometer atau masa berlaku STNK / KIR / Asuransi &le; 30 hari.</p>
            </div>
        </div>
        <i data-lucide="chevron-down" class="ic muted chev"></i>
    </div>

    <div class="alert-panel__body">
        <div class="grid-cards">
            @foreach($maintenanceAlerts as $alert)
            <div class="alert-card {{ $alert['severity'] === 'critical' ? 'is-critical' : '' }}">
                <div class="row between">
                    <span class="plate">{{ $alert['plate_number'] }}</span>
                    <span class="xs muted">{{ $alert['branch_code'] }} &bull; {{ $alert['vehicle_name'] }}</span>
                </div>

                <div class="stack-sm">
                    @if($alert['is_service_due'])
                        <p class="xs strong text-red">
                            Servis Jatuh Tempo: +{{ number_format($alert['km_since_service']) }} km (interval {{ number_format($alert['service_interval_km']) }} km)
                        </p>
                    @endif

                    @foreach($alert['expiring_documents'] as $doc)
                        <p class="xs {{ $doc['is_expired'] ? 'strong text-red' : 'text-amber' }}">
                            {{ $doc['document'] }}: {{ $doc['expiry_date'] }}
                            ({{ $doc['is_expired'] ? 'Kedaluwarsa '.abs($doc['days_remaining']).' hari lalu' : $doc['days_remaining'].' hari lagi' }})
                        </p>
                    @endforeach
                </div>

                <div class="row end mt-4">
                    <button type="button"
                            data-maintenance-btn
                            data-action="{{ route('admin.vehicles.maintenance.store', $alert['vehicle_id']) }}"
                            data-plate="{{ $alert['plate_number'] }}"
                            data-odo="{{ (int) $alert['current_odometer'] }}"
                            class="btn btn-dark btn-xs">
                        <i data-lucide="wrench" class="ic ic-xs"></i>
                        Catat Servis
                    </button>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</section>
@endif

<!-- Section Navigation Tabs -->
<div class="tabs" role="tablist" data-tab-group="admin">
    <button type="button" role="tab" aria-selected="{{ $initialTab === 'bookings' ? 'true' : 'false' }}" data-tab="bookings" class="tab {{ $initialTab === 'bookings' ? 'is-active' : '' }}">
        <i data-lucide="clipboard-check" class="ic ic-sm"></i>
        <span>Persetujuan &amp; Pengembalian</span>
        @if($actionablePending > 0)
            <span class="count-pill count-pill--amber">{{ $actionablePending }}</span>
        @endif
    </button>
    <button type="button" role="tab" aria-selected="{{ $initialTab === 'reports' ? 'true' : 'false' }}" data-tab="reports" class="tab {{ $initialTab === 'reports' ? 'is-active' : '' }}">
        <i data-lucide="bar-chart-3" class="ic ic-sm"></i>
        <span>Analitik Cost/KM &amp; Utilisasi</span>
    </button>
    <button type="button" role="tab" aria-selected="{{ $initialTab === 'vehicles' ? 'true' : 'false' }}" data-tab="vehicles" class="tab {{ $initialTab === 'vehicles' ? 'is-active' : '' }}">
        <i data-lucide="truck" class="ic ic-sm"></i>
        <span>Master Armada ({{ $totalVehicles }}) &amp; Driver ({{ $drivers->count() }})</span>
    </button>
</div>

<!-- TAB 1: BOOKINGS APPROVAL & RETURN -->
<section data-tab-panel-group="admin" data-tab-panel="bookings" class="card" {{ $initialTab !== 'bookings' ? 'hidden' : '' }}>
    <div class="toolbar">
        <div>
            <h2 class="card__title">Daftar Transaksi Peminjaman</h2>
            <p class="card__sub">Total {{ $totalBookings }} transaksi pada cakupan cabang aktif</p>
        </div>

        <div class="row wrap">
            <div class="search">
                <i data-lucide="search" class="ic ic-xs"></i>
                <input type="search" class="input" placeholder="Cari kode, pemohon, plat..." data-search-table="adminBookingsTable" aria-label="Cari transaksi">
            </div>
            <div class="seg" data-filter-table="adminBookingsTable">
                <button type="button" data-filter="all" class="is-active">Semua</button>
                <button type="button" data-filter="pending,pending_admin_approval">Siap Disetujui</button>
                <button type="button" data-filter="pending_head_approval">Menunggu Kadiv</button>
                <button type="button" data-filter="approved">Approved</button>
                <button type="button" data-filter="completed">Completed</button>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table table--stack" id="adminBookingsTable">
            <thead>
                <tr>
                    <th>Kode / Cabang</th>
                    <th>Pemohon / Divisi</th>
                    <th>Kendaraan &amp; Pengemudi</th>
                    <th>Jadwal &amp; Tujuan</th>
                    <th>Status</th>
                    <th class="actions">Aksi Admin</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bookings as $booking)
                @php
                    $badgeClass = match($booking->status) {
                        'pending'                => 'badge-amber',
                        'pending_head_approval'  => 'badge-orange',
                        'pending_admin_approval' => 'badge-indigo',
                        'approved'               => 'badge-blue',
                        'completed'              => 'badge-green',
                        'rejected'               => 'badge-red',
                        default                  => 'badge-gray',
                    };
                    $statusLabel = match($booking->status) {
                        'pending'                => 'Pending',
                        'pending_head_approval'  => 'Menunggu Kadiv',
                        'pending_admin_approval' => 'Siap Admin',
                        'approved'               => 'Approved',
                        'completed'              => 'Completed',
                        'rejected'               => 'Rejected',
                        'cancelled'              => 'Cancelled',
                        default                  => $booking->status,
                    };
                    $canAdminDecide = in_array($booking->status, ['pending', 'pending_admin_approval'], true);
                    $plateNumber = $booking->vehicle?->plate_number ?? '-';
                    $currentOdometer = (int) ($booking->vehicle?->current_odometer ?? 0);
                @endphp
                <tr data-status="{{ $booking->status }}">
                    <td data-label="Kode">
                        <span class="mono strong">{{ $booking->booking_code }}</span>
                        @if($booking->branch)
                            <span class="cell-sub">{{ $booking->branch->code }} &mdash; {{ $booking->branch->city }}</span>
                        @endif
                    </td>
                    <td data-label="Pemohon">
                        <span class="cell-main xs">{{ $booking->user?->name ?? '-' }}</span>
                        <span class="cell-sub">{{ $booking->division?->code ?? '-' }} &mdash; {{ $booking->division?->name ?? '-' }}</span>
                    </td>
                    <td data-label="Kendaraan">
                        <span class="plate">{{ $plateNumber }}</span>
                        <span class="cell-sub">KM {{ number_format($currentOdometer) }} &bull; <span class="text-cyan">{{ $booking->driver_name }}</span></span>
                    </td>
                    <td data-label="Jadwal">
                        <span class="cell-main xs">{{ $booking->start_time->format('d M H:i') }} – {{ $booking->end_time->format('d M H:i') }}</span>
                        <span class="cell-sub truncate max-w-xs">{{ $booking->destination }}</span>
                    </td>
                    <td data-label="Status">
                        <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                    </td>
                    <td class="actions" data-label="Aksi">
                        @if($canAdminDecide)
                            <div class="inline-actions">
                                <form method="POST" action="{{ route('admin.bookings.approve', $booking) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-success btn-xs">
                                        <i data-lucide="check" class="ic ic-xs"></i> Setujui
                                    </button>
                                </form>
                                <button type="button"
                                        data-reject-btn
                                        data-action="{{ route('admin.bookings.reject', $booking) }}"
                                        data-code="{{ $booking->booking_code }}"
                                        data-destination="{{ $booking->destination }}"
                                        class="btn btn-danger-soft btn-xs">
                                    <i data-lucide="x" class="ic ic-xs"></i> Tolak
                                </button>
                            </div>
                        @elseif($booking->status === 'pending_head_approval')
                            <span class="xs text-amber strong">Menunggu Kadiv</span>
                        @elseif($booking->status === 'approved')
                            <button type="button"
                                    data-return-btn
                                    data-action="{{ route('admin.bookings.return', $booking) }}"
                                    data-code="{{ $booking->booking_code }}"
                                    data-plate="{{ $plateNumber }}"
                                    data-odo="{{ $currentOdometer }}"
                                    class="btn btn-primary btn-xs">
                                <i data-lucide="corner-down-left" class="ic ic-xs"></i> Catat Kembali
                            </button>
                        @elseif($booking->returnLog)
                            <div class="right">
                                <span class="badge badge-plain badge-green">+{{ number_format($booking->returnLog->distance_km) }} km</span>
                                @if($booking->returnLog->totalOperationalCost() > 0)
                                    <span class="cell-sub">Rp {{ number_format($booking->returnLog->totalOperationalCost(), 0, ',', '.') }}</span>
                                @endif
                            </div>
                        @elseif($booking->status === 'rejected')
                            <span class="xs text-red">Ditolak</span>
                        @elseif($booking->status === 'cancelled')
                            <span class="xs subtle">Dibatalkan</span>
                        @else
                            <span class="xs subtle">Selesai</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr class="empty-row">
                    <td colspan="6">Belum ada transaksi peminjaman.</td>
                </tr>
                @endforelse
                <tr class="empty-row" data-filter-empty hidden>
                    <td colspan="6">Tidak ada transaksi yang cocok dengan filter pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $bookings])
</section>

<!-- TAB 2: ANALYTICS, COST PER KM & CROSS-BRANCH REPORTS -->
<section data-tab-panel-group="admin" data-tab-panel="reports" class="stack" {{ $initialTab !== 'reports' ? 'hidden' : '' }}>
    @if($currentUser->isSuperAdmin() && $branchComparisonReport->isNotEmpty())
    <div class="card">
        <div class="card__head">
            <div>
                <h2 class="card__title">Perbandingan Utilisasi &amp; Cost per KM Lintas Cabang ({{ $selectedMonth }})</h2>
                <p class="card__sub">Evaluasi strategis alokasi unit antar cabang nasional (khusus Super Admin).</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th>Cabang</th>
                        <th class="num">Armada</th>
                        <th class="num">Booking</th>
                        <th class="num">Jarak (KM)</th>
                        <th class="num">Cost / KM</th>
                        <th class="num">Rata-rata Utilisasi</th>
                        <th>Rekomendasi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($branchComparisonReport as $bRow)
                    @php
                        $recClass = match($bRow['recommendation']) {
                            'Kandidat Tambah Unit' => 'badge-red',
                            'Optimal' => 'badge-green',
                            default => 'badge-amber',
                        };
                    @endphp
                    <tr>
                        <td data-label="Cabang" class="cell-main">{{ $bRow['branch_code'] }} &mdash; {{ $bRow['branch_name'] }}</td>
                        <td data-label="Armada" class="num">{{ $bRow['total_vehicles'] }} unit</td>
                        <td data-label="Booking" class="num strong">{{ $bRow['total_bookings'] }}</td>
                        <td data-label="Jarak" class="num">{{ number_format($bRow['total_distance_km']) }}</td>
                        <td data-label="Cost/KM" class="num mono">Rp {{ number_format($bRow['cost_per_km'], 0, ',', '.') }}</td>
                        <td data-label="Utilisasi" class="num bold">{{ $bRow['avg_utilization_percent'] }}%</td>
                        <td data-label="Rekomendasi">
                            <span class="badge badge-plain {{ $recClass }}">{{ $bRow['recommendation'] }}</span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <div class="grid-2">
        <!-- Division Chart & Cost per KM Table -->
        <div class="card">
            <div class="card__head">
                <div>
                    <h2 class="card__title">Pemakaian &amp; Cost per KM per Divisi ({{ $selectedMonth }})</h2>
                    <p class="card__sub">Mencakup seluruh divisi termasuk divisi dengan 0 peminjaman.</p>
                </div>
            </div>
            <div class="card__body stack">
                <div style="position:relative;height:220px">
                    <canvas id="divisionUsageChart"></canvas>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Divisi</th>
                                <th class="num">Booking</th>
                                <th class="num">Jam</th>
                                <th class="num">KM</th>
                                <th class="num">Cost / KM</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($divisionReport as $row)
                            <tr>
                                <td class="cell-main xs">{{ $row['division_code'] }} &mdash; {{ $row['division_name'] }}</td>
                                <td class="num strong xs">{{ $row['total_bookings'] }}</td>
                                <td class="num xs">{{ $row['total_hours'] }}</td>
                                <td class="num xs">{{ number_format($row['total_distance_km']) }}</td>
                                <td class="num mono">Rp {{ number_format($row['cost_per_km'], 0, ',', '.') }}</td>
                            </tr>
                            @empty
                            <tr class="empty-row">
                                <td colspan="5">Belum ada data pemakaian divisi pada periode ini.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Utilization Table with Cost per KM & Decision Badge -->
        <div class="card">
            <div class="card__head">
                <div>
                    <h2 class="card__title">Utilisasi, Cost per KM &amp; Rekomendasi Unit ({{ $selectedMonth }})</h2>
                    <p class="card__sub">&gt;85%: Tambah Unit &bull; 25–85%: Optimal &bull; &lt;25%: Relokasi Cabang</p>
                </div>
            </div>
            <div class="table-wrap table-wrap--scroll">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Unit</th>
                            <th class="num">Cost / KM</th>
                            <th style="min-width:185px">Utilisasi &amp; Keputusan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($utilizationReport as $row)
                        @php
                            $barWidth = min(100, $row['utilization_percent']);
                            $recClass = match($row['recommendation']) {
                                'Kandidat Tambah Unit' => 'badge-red',
                                'Optimal' => 'badge-green',
                                default => 'badge-amber',
                            };
                            $barClass = $row['utilization_percent'] > 85
                                ? 'progress__bar--red'
                                : ($row['utilization_percent'] >= 25 ? '' : 'progress__bar--amber');
                        @endphp
                        <tr>
                            <td>
                                <span class="plate">{{ $row['plate_number'] }}</span>
                                <span class="xs muted">({{ $row['branch_code'] }})</span>
                                <span class="cell-sub">{{ $row['vehicle_name'] }}</span>
                            </td>
                            <td class="num">
                                <span class="mono strong">Rp {{ number_format($row['cost_per_km'], 0, ',', '.') }}</span>
                                <span class="cell-sub">{{ number_format($row['total_distance_km']) }} km &bull; {{ $row['used_hours'] }} jam</span>
                            </td>
                            <td>
                                <div class="row between mb-4" style="margin-bottom:6px">
                                    <span class="xs bold tabular">{{ $row['utilization_percent'] }}%</span>
                                    <span class="badge badge-plain {{ $recClass }}">{{ $row['recommendation'] }}</span>
                                </div>
                                <div class="progress">
                                    <div class="progress__bar {{ $barClass }}" style="width:{{ $barWidth }}%"></div>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr class="empty-row">
                            <td colspan="3">Belum ada unit armada pada cakupan cabang ini.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- TAB 3: MASTER FLEET & DRIVER POOL -->
<section data-tab-panel-group="admin" data-tab-panel="vehicles" class="stack" {{ $initialTab !== 'vehicles' ? 'hidden' : '' }}>
    <!-- Add Vehicle Form -->
    <div class="card">
        <div class="card__head">
            <div>
                <h2 class="card__title">Tambah Unit Kendaraan Baru</h2>
                <p class="card__sub">Daftarkan unit baru beserta jadwal interval servis dan masa berlaku dokumen.</p>
            </div>
        </div>
        <div class="card__body">
            <form method="POST" action="{{ route('admin.vehicles.store') }}" class="form-grid">
                @csrf
                <input type="hidden" name="_tab" value="vehicles">
                <input type="hidden" name="_form" value="create_vehicle">
                @if($currentUser->isSuperAdmin())
                    <div class="field">
                        <label class="label">Cabang</label>
                        <select name="branch_id" class="select">
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected($isVehicleFormOld && (int) old('branch_id') === $branch->id)>
                                    {{ $branch->code }} — {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="field">
                    <label class="label">No. Polisi</label>
                    <input type="text" name="plate_number" value="{{ $isVehicleFormOld ? old('plate_number') : '' }}" placeholder="B 1099 NLG" required class="input">
                </div>
                <div class="field">
                    <label class="label">Nama / Model Unit</label>
                    <input type="text" name="name" value="{{ $isVehicleFormOld ? old('name') : '' }}" placeholder="Toyota Innova Zenix" required class="input">
                </div>
                <div class="field">
                    <label class="label">Jenis Armada</label>
                    @php $oldVehicleType = $isVehicleFormOld ? old('type', 'mobil_dinas') : 'mobil_dinas'; @endphp
                    <select name="type" class="select">
                        <option value="mobil_dinas" @selected($oldVehicleType === 'mobil_dinas')>Mobil Dinas</option>
                        <option value="van_logistik" @selected($oldVehicleType === 'van_logistik')>Van Logistik</option>
                    </select>
                </div>
                <div class="field">
                    <label class="label">Merek</label>
                    <input type="text" name="brand" value="{{ $isVehicleFormOld ? old('brand') : '' }}" placeholder="Toyota, Daihatsu..." required class="input">
                </div>
                <div class="field">
                    <label class="label">Tahun</label>
                    <input type="number" name="year" value="{{ $isVehicleFormOld ? old('year', 2025) : 2025 }}" min="2010" max="2035" required class="input">
                </div>
                <div class="field">
                    <label class="label">Kapasitas</label>
                    <input type="number" name="capacity" value="{{ $isVehicleFormOld ? old('capacity', 7) : 7 }}" min="1" max="30" required class="input">
                </div>
                <div class="field">
                    <label class="label">Odometer Awal (KM)</label>
                    <input type="number" name="current_odometer" value="{{ $isVehicleFormOld ? old('current_odometer', 0) : 0 }}" min="0" max="4294967295" required class="input">
                </div>
                <div class="field">
                    <label class="label">Interval Servis (KM)</label>
                    <input type="number" name="service_interval_km" value="{{ $isVehicleFormOld ? old('service_interval_km', 10000) : 10000 }}" min="1000" max="100000" class="input">
                </div>
                <div class="field">
                    <label class="label">STNK Berlaku s.d.</label>
                    <input type="date" name="stnk_expiry" value="{{ $isVehicleFormOld ? old('stnk_expiry') : '' }}" class="input">
                </div>
                <div class="field">
                    <label class="label">KIR Berlaku s.d. (Van)</label>
                    <input type="date" name="kir_expiry" value="{{ $isVehicleFormOld ? old('kir_expiry') : '' }}" class="input">
                </div>
                <div class="field">
                    <label class="label">Asuransi Berlaku s.d.</label>
                    <input type="date" name="insurance_expiry" value="{{ $isVehicleFormOld ? old('insurance_expiry') : '' }}" class="input">
                </div>
                <div class="field span-full" style="align-items:flex-end">
                    <button type="submit" class="btn btn-dark">
                        <i data-lucide="plus" class="ic ic-sm"></i>
                        Tambah Unit Kendaraan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Master Fleet Table -->
    <div class="card">
        <div class="card__head">
            <div>
                <h2 class="card__title">Inventaris Armada Operasional ({{ $totalVehicles }} Unit)</h2>
                <p class="card__sub">Pantau status ketersediaan, odometer servis, dan masa berlaku dokumen tiap unit.</p>
            </div>
            <div class="search">
                <i data-lucide="search" class="ic ic-xs"></i>
                <input type="search" class="input" placeholder="Cari plat atau model..." data-search-table="adminVehiclesTable" aria-label="Cari armada">
            </div>
        </div>
        <div class="table-wrap">
            <table class="table table--stack" id="adminVehiclesTable">
                <thead>
                    <tr>
                        <th>No. Polisi / Cabang</th>
                        <th>Unit &amp; Jenis</th>
                        <th class="num">Odometer / Servis</th>
                        <th>Dokumen (STNK/KIR)</th>
                        <th>Status</th>
                        <th class="actions">Aksi &amp; Servis</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vehicles as $vehicle)
                    <tr data-row="1">
                        <td data-label="No. Polisi">
                            <span class="plate">{{ $vehicle->plate_number }}</span>
                            <span class="cell-sub">{{ $vehicle->branch?->code ?? '-' }} &mdash; {{ $vehicle->branch?->city ?? '-' }}</span>
                        </td>
                        <td data-label="Unit">
                            <span class="cell-main xs">{{ $vehicle->name }} ({{ $vehicle->year }})</span>
                            <span class="cell-sub">{{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas' : 'Van Logistik' }}</span>
                        </td>
                        <td data-label="Odometer" class="num mono">
                            <span>{{ number_format($vehicle->current_odometer) }} km</span>
                            <span class="cell-sub {{ $vehicle->isServiceDue() ? 'text-red strong' : '' }}">
                                Servis: {{ number_format($vehicle->last_service_odometer ?? 0) }} km
                            </span>
                        </td>
                        <td data-label="Dokumen" class="xs muted">
                            <span>STNK: {{ $vehicle->stnk_expiry?->format('d M Y') ?? '—' }}</span>
                            @if($vehicle->kir_expiry)
                                <span class="cell-sub">KIR: {{ $vehicle->kir_expiry->format('d M Y') }}</span>
                            @endif
                        </td>
                        <td data-label="Status">
                            <span class="badge {{ $vehicle->status === 'available' ? 'badge-green' : ($vehicle->status === 'maintenance' ? 'badge-amber' : 'badge-gray') }}">
                                {{ $vehicle->status }}
                            </span>
                        </td>
                        <td class="actions" data-label="Aksi">
                            <div class="inline-actions">
                                <button type="button"
                                        data-maintenance-btn
                                        data-action="{{ route('admin.vehicles.maintenance.store', $vehicle) }}"
                                        data-plate="{{ $vehicle->plate_number }}"
                                        data-odo="{{ (int) $vehicle->current_odometer }}"
                                        class="btn btn-secondary btn-xs">
                                    Servis
                                </button>
                                <form method="POST" action="{{ route('admin.vehicles.status', $vehicle) }}" class="inline-actions">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="_tab" value="vehicles">
                                    <select name="status" class="select select-sm" style="width:auto" aria-label="Status kendaraan">
                                        <option value="available" @selected($vehicle->status === 'available')>Available</option>
                                        <option value="maintenance" @selected($vehicle->status === 'maintenance')>Maintenance</option>
                                        <option value="inactive" @selected($vehicle->status === 'inactive')>Inactive</option>
                                    </select>
                                    <button type="submit" class="btn btn-dark btn-xs">Simpan</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr class="empty-row">
                        <td colspan="6">Belum ada unit kendaraan terdaftar pada cakupan cabang ini.</td>
                    </tr>
                    @endforelse
                    <tr class="empty-row" data-filter-empty hidden>
                        <td colspan="6">Tidak ada unit armada yang cocok dengan pencarian.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Master Driver Pool -->
    <div class="card">
        <div class="card__head">
            <div>
                <h2 class="card__title">Master Pengemudi Pool ({{ $drivers->count() }} Pengemudi)</h2>
                <p class="card__sub">Kelola pengemudi resmi cabang beserta validasi golongan &amp; masa berlaku SIM.</p>
            </div>
        </div>
        <div class="card__body stack">
            <form method="POST" action="{{ route('admin.drivers.store') }}" class="card card--muted">
                @csrf
                <input type="hidden" name="_tab" value="vehicles">
                <input type="hidden" name="_form" value="create_driver">
                <div class="card__body form-grid">
                    @if($currentUser->isSuperAdmin())
                        <div class="field">
                            <label class="label">Cabang</label>
                            <select name="branch_id" class="select">
                                @foreach($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected($isDriverFormOld && (int) old('branch_id') === $branch->id)>
                                        {{ $branch->code }} — {{ $branch->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="field">
                        <label class="label">Divisi</label>
                        <select name="division_id" class="select">
                            @foreach($divisions as $div)
                                <option value="{{ $div->id }}" @selected($isDriverFormOld && (int) old('division_id') === $div->id)>
                                    {{ $div->code }} — {{ $div->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">NIK Pengemudi</label>
                        <input type="text" name="employee_code" value="{{ $isDriverFormOld ? old('employee_code') : '' }}" placeholder="DRV-010" required class="input">
                    </div>
                    <div class="field">
                        <label class="label">Nama Lengkap</label>
                        <input type="text" name="name" value="{{ $isDriverFormOld ? old('name') : '' }}" placeholder="Nama Lengkap Pengemudi" required class="input">
                    </div>
                    <div class="field">
                        <label class="label">Email</label>
                        <input type="email" name="email" value="{{ $isDriverFormOld ? old('email') : '' }}" placeholder="driver@nusantaralogistik.co.id" required class="input">
                    </div>
                    <div class="field">
                        <label class="label">No. WhatsApp</label>
                        <input type="text" name="phone" value="{{ $isDriverFormOld ? old('phone') : '' }}" placeholder="0812..." class="input">
                    </div>
                    <div class="field">
                        <label class="label">Nomor SIM</label>
                        <input type="text" name="license_number" value="{{ $isDriverFormOld ? old('license_number') : '' }}" placeholder="3171-B1-..." required class="input">
                    </div>
                    <div class="field">
                        <label class="label">Golongan SIM</label>
                        @php $oldLicenseType = $isDriverFormOld ? old('license_type', 'SIM_B1') : 'SIM_B1'; @endphp
                        <select name="license_type" class="select">
                            <option value="SIM_A" @selected($oldLicenseType === 'SIM_A')>SIM A (Mobil Dinas)</option>
                            <option value="SIM_B1" @selected($oldLicenseType === 'SIM_B1')>SIM B1 (Mobil Dinas &amp; Van)</option>
                            <option value="SIM_B2" @selected($oldLicenseType === 'SIM_B2')>SIM B2 (Seluruh Armada)</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Masa Berlaku SIM</label>
                        <input type="date" name="license_expiry" value="{{ $isDriverFormOld ? old('license_expiry') : '' }}" required class="input">
                    </div>
                    <div class="field span-full" style="align-items:flex-end">
                        <button type="submit" class="btn btn-cyan">
                            <i data-lucide="user-plus" class="ic ic-sm"></i>
                            Daftarkan Pengemudi
                        </button>
                    </div>
                </div>
            </form>

            <div class="table-wrap">
                <table class="table table--stack">
                    <thead>
                        <tr>
                            <th>Nama &amp; NIK</th>
                            <th>Cabang</th>
                            <th>Golongan &amp; No. SIM</th>
                            <th>Masa Berlaku SIM</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($drivers as $drv)
                        <tr>
                            <td data-label="Pengemudi">
                                <span class="cell-main xs">{{ $drv->user?->name ?? '-' }}</span>
                                <span class="cell-sub">{{ $drv->user?->employee_code ?? '-' }} &bull; {{ $drv->user?->email ?? '-' }}</span>
                            </td>
                            <td data-label="Cabang" class="xs">{{ $drv->branch?->code ?? '-' }}</td>
                            <td data-label="SIM" class="mono strong">{{ $drv->license_type }} &bull; {{ $drv->license_number }}</td>
                            <td data-label="Berlaku" class="xs">{{ $drv->license_expiry->format('d M Y') }}</td>
                            <td data-label="Status">
                                <span class="badge {{ $drv->status === 'available' ? 'badge-green' : ($drv->status === 'on_duty' ? 'badge-cyan' : 'badge-gray') }}">
                                    {{ $drv->status }}
                                </span>
                            </td>
                        </tr>
                        @empty
                        <tr class="empty-row">
                            <td colspan="5">Belum ada pengemudi pool terdaftar.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- Modal Tolak Pengajuan -->
<div id="rejectModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="rejectModalTitle">
    <div class="modal__panel">
        <div class="modal__head">
            <div>
                <h3 id="rejectModalTitle" class="modal__title">Tolak Pengajuan</h3>
                <p id="rejectModalInfo" class="modal__sub"></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-modal-close aria-label="Tutup">
                <i data-lucide="x" class="ic"></i>
            </button>
        </div>
        <form id="rejectModalForm" method="POST" action="">
            @csrf @method('PATCH')
            <div class="modal__body">
                <div class="field">
                    <label for="rejectReasonInput" class="label">Alasan Penolakan (Wajib)</label>
                    <textarea id="rejectReasonInput" name="rejection_reason" rows="3" required
                              placeholder="Tuliskan alasan penolakan pengajuan..." class="textarea"></textarea>
                </div>
            </div>
            <div class="modal__foot">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-danger">Konfirmasi Tolak</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Catat Pengembalian -->
<div id="returnModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="returnModalTitle">
    <div class="modal__panel modal__panel--lg">
        <div class="modal__head">
            <div>
                <h3 id="returnModalTitle" class="modal__title">Catat Pengembalian &amp; Biaya Perjalanan</h3>
                <p id="returnModalInfo" class="modal__sub"></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-modal-close aria-label="Tutup">
                <i data-lucide="x" class="ic"></i>
            </button>
        </div>
        <form id="returnModalForm" method="POST" action="">
            @csrf
            <div class="modal__body">
                <div class="field">
                    <label for="returnOdometerInput" class="label">Odometer Akhir (KM)</label>
                    <input id="returnOdometerInput" type="number" name="end_odometer" min="0" max="4294967295" required class="input">
                </div>
                <div class="form-grid form-grid--2">
                    <div class="field">
                        <label class="label">Level BBM</label>
                        <select name="fuel_level" class="select">
                            <option value="full">Penuh (Full)</option>
                            <option value="three_quarters">3/4 Tangki</option>
                            <option value="half">1/2 Tangki</option>
                            <option value="quarter">1/4 Tangki</option>
                            <option value="empty">Kosong</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label">Kondisi Fisik</label>
                        <select name="condition_status" class="select">
                            <option value="good">Baik</option>
                            <option value="minor_damage">Rusak Ringan</option>
                            <option value="major_damage">Rusak Berat</option>
                        </select>
                    </div>
                </div>
                <div class="form-grid form-grid--3">
                    <div class="field">
                        <label class="label">Biaya BBM (Rp)</label>
                        <input type="number" name="fuel_cost" value="0" min="0" max="9999999999.99" step="0.01" class="input">
                    </div>
                    <div class="field">
                        <label class="label">Biaya Tol (Rp)</label>
                        <input type="number" name="toll_cost" value="0" min="0" max="9999999999.99" step="0.01" class="input">
                    </div>
                    <div class="field">
                        <label class="label">Biaya Lain (Rp)</label>
                        <input type="number" name="other_cost" value="0" min="0" max="9999999999.99" step="0.01" class="input">
                    </div>
                </div>
                <div class="field">
                    <label class="label">Catatan Kondisi (Opsional)</label>
                    <input type="text" name="notes" placeholder="Contoh: Unit bersih, struk tol terlampir" class="input">
                </div>
            </div>
            <div class="modal__foot">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Catat Servis Preventif -->
<div id="maintenanceModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="maintenanceModalTitle">
    <div class="modal__panel">
        <div class="modal__head">
            <div>
                <h3 id="maintenanceModalTitle" class="modal__title">Catat Servis Berkala</h3>
                <p id="maintenanceModalInfo" class="modal__sub"></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-modal-close aria-label="Tutup">
                <i data-lucide="x" class="ic"></i>
            </button>
        </div>
        <form id="maintenanceModalForm" method="POST" action="">
            @csrf
            <input type="hidden" name="_tab" id="maintenanceTabInput" value="vehicles">
            <div class="modal__body">
                <div class="form-grid form-grid--2">
                    <div class="field">
                        <label class="label">Tanggal Servis</label>
                        <input type="date" name="service_date" value="{{ now()->format('Y-m-d') }}" required class="input">
                    </div>
                    <div class="field">
                        <label for="maintenanceOdoInput" class="label">Odometer Servis (KM)</label>
                        <input id="maintenanceOdoInput" type="number" name="odometer_at_service" min="0" max="4294967295" required class="input">
                    </div>
                </div>
                <div class="field">
                    <label class="label">Biaya Servis (Rp)</label>
                    <input type="number" name="cost" value="850000" min="0" max="9999999999.99" step="0.01" required class="input">
                </div>
                <div class="field">
                    <label class="label">Rincian Pekerjaan</label>
                    <input type="text" name="description" required placeholder="Ganti oli mesin, filter udara & pengecekan rem" class="input">
                </div>
                <label class="check">
                    <input type="checkbox" name="restore_available" value="1" checked>
                    <span>Kembalikan status kendaraan ke Available setelah servis</span>
                </label>
            </div>
            <div class="modal__foot">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-dark">Simpan Servis</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    var divisionData = @json($divisionReport->values());
    var chartInitialized = false;

    function getActiveAdminTab() {
        var activeBtn = document.querySelector('[data-tab-group="admin"] [data-tab].is-active, [data-tab-group="admin"] [data-tab][aria-selected="true"]');
        if (activeBtn) {
            return activeBtn.getAttribute('data-tab') || '';
        }
        return (window.location.hash || '').replace(/^#/, '');
    }

    function syncAdminFilterTab(name) {
        var input = document.getElementById('adminFilterTabInput');
        if (!input) return;
        var active = name || getActiveAdminTab();
        var shouldSend = Boolean(active && active !== 'bookings');
        input.disabled = !shouldSend;
        input.value = shouldSend ? active : '';
    }

    function initDivisionChart() {
        if (chartInitialized) return;
        var canvas = document.getElementById('divisionUsageChart');
        if (!canvas) return;
        chartInitialized = true;

        window.NF.loadScript('https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js')
            .then(function () {
                if (!window.Chart) return;
                new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: divisionData.map(function (d) { return d.division_code; }),
                        datasets: [{
                            label: 'Total Durasi (Jam)',
                            data: divisionData.map(function (d) { return d.total_hours; }),
                            backgroundColor: ['#1d4ed8', '#0e7490', '#d97706', '#475467'],
                            borderRadius: 6,
                            maxBarThickness: 44
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, grid: { color: '#f2f4f7' } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            })
            .catch(function () { chartInitialized = false; });
    }

    document.addEventListener('tab:shown', function (e) {
        if (!e.detail) return;
        if (e.detail.group === 'admin') {
            syncAdminFilterTab(e.detail.name);
        }
        if (e.detail.name === 'reports') {
            initDivisionChart();
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        var activeTab = getActiveAdminTab();
        syncAdminFilterTab(activeTab);

        var reportsPanel = document.querySelector('[data-tab-panel="reports"]');
        if (activeTab === 'reports' || location.hash === '#reports' || (reportsPanel && !reportsPanel.hasAttribute('hidden'))) {
            initDivisionChart();
        }

        var filterForm = document.getElementById('adminFilterForm');
        if (filterForm) {
            filterForm.addEventListener('submit', function () {
                syncAdminFilterTab();
            });
        }
    });

    function openRejectModal(actionUrl, code, destination) {
        var form = document.getElementById('rejectModalForm');
        if (form) {
            form.reset();
            form.action = actionUrl;
        }
        document.getElementById('rejectModalInfo').textContent = code + ' — Tujuan: ' + destination;
        window.NF.openModal('rejectModal');
    }

    function openReturnModal(actionUrl, code, plate, currentOdo) {
        var form = document.getElementById('returnModalForm');
        var numericOdo = Math.max(0, Number(currentOdo) || 0);
        if (form) {
            form.reset();
            form.action = actionUrl;
        }
        document.getElementById('returnModalInfo').textContent = code + ' · ' + plate + ' (Odometer saat ini: ' + numericOdo.toLocaleString('id-ID') + ' km)';
        var input = document.getElementById('returnOdometerInput');
        if (input) {
            input.min = String(numericOdo);
            input.value = String(Math.min(4294967295, numericOdo + 25));
        }
        window.NF.openModal('returnModal');
    }

    function openMaintenanceModal(actionUrl, plate, currentOdo) {
        var form = document.getElementById('maintenanceModalForm');
        var numericOdo = Math.max(0, Number(currentOdo) || 0);
        if (form) {
            form.reset();
            form.action = actionUrl;
        }
        document.getElementById('maintenanceModalInfo').textContent = 'Unit: ' + plate + ' (Odometer tercatat: ' + numericOdo.toLocaleString('id-ID') + ' km)';
        var input = document.getElementById('maintenanceOdoInput');
        if (input) {
            input.value = String(Math.min(4294967295, numericOdo));
        }
        window.NF.openModal('maintenanceModal');
    }

    document.addEventListener('click', function (e) {
        var closest = window.NF && typeof window.NF.closestEl === 'function'
            ? window.NF.closestEl
            : function (el, sel) { return el && el.closest ? el.closest(sel) : null; };

        var rejectBtn = closest(e.target, '[data-reject-btn]');
        if (rejectBtn) {
            openRejectModal(
                rejectBtn.getAttribute('data-action') || '',
                rejectBtn.getAttribute('data-code') || '',
                rejectBtn.getAttribute('data-destination') || ''
            );
            return;
        }

        var returnBtn = closest(e.target, '[data-return-btn]');
        if (returnBtn) {
            openReturnModal(
                returnBtn.getAttribute('data-action') || '',
                returnBtn.getAttribute('data-code') || '',
                returnBtn.getAttribute('data-plate') || '',
                returnBtn.getAttribute('data-odo') || 0
            );
            return;
        }

        var maintBtn = closest(e.target, '[data-maintenance-btn]');
        if (maintBtn) {
            openMaintenanceModal(
                maintBtn.getAttribute('data-action') || '',
                maintBtn.getAttribute('data-plate') || '',
                maintBtn.getAttribute('data-odo') || 0
            );
        }
    });
</script>
@endpush
