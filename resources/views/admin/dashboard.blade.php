@extends('layouts.app')

@section('title', 'Dashboard Administrator Armada')

@push('head')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
@endpush

@section('content')
@php
    $currentUser       = auth()->user();
    $totalVehicles     = $vehicles->count();
    $availableVehicles = $vehicles->where('status', 'available')->count();
    $actionablePending = $bookings->whereIn('status', ['pending', 'pending_admin_approval'])->count();
    $headPending       = $bookings->where('status', 'pending_head_approval')->count();
    $approvedBookings  = $bookings->where('status', 'approved')->count();
    $avgUtilization    = $utilizationReport->count() > 0
        ? round($utilizationReport->avg('utilization_percent'), 2)
        : 0;
    $alertCount        = $maintenanceAlerts->count();
@endphp

<!-- Top Header, Branch Scoping & Period Filter -->
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Dashboard Administrator Armada</h1>
            @if($currentUser->isSuperAdmin())
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase bg-indigo-100 text-indigo-700">
                    Super Admin &bull; {{ $selectedBranchId ? ($branches->firstWhere('id', $selectedBranchId)?->name ?? 'Cabang') : 'Semua Cabang' }}
                </span>
            @elseif($currentUser->branch)
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase bg-emerald-100 text-emerald-700">
                    {{ $currentUser->branch->code }} — {{ $currentUser->branch->name }}
                </span>
            @endif
        </div>
        <p class="text-sm text-slate-500 mt-0.5">
            Monitoring persetujuan berjenjang, perawatan preventif odometer, Cost per KM, utilisasi, dan master armada.
        </p>
    </div>

    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-center gap-2">
        @if($currentUser->isSuperAdmin())
            <select name="branch_id"
                    class="bg-white border border-slate-300 rounded-xl px-3.5 py-2 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none">
                <option value="">Semua Cabang (Nasional)</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($selectedBranchId === $branch->id)>
                        {{ $branch->code }} — {{ $branch->name }}
                    </option>
                @endforeach
            </select>
        @endif

        <input type="month" name="month" value="{{ $selectedMonth }}"
               class="bg-white border border-slate-300 rounded-xl px-3.5 py-2 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none">
        <button type="submit"
                class="inline-flex items-center gap-1.5 bg-slate-900 hover:bg-slate-800 text-white px-4 py-2 rounded-xl text-sm font-semibold transition-colors">
            <i data-lucide="filter" class="w-4 h-4"></i>
            Filter
        </button>
        <a href="{{ route('admin.reports.export', array_filter(['month' => $selectedMonth, 'branch_id' => $selectedBranchId])) }}"
           class="inline-flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-sm font-semibold shadow-sm transition-colors">
            <i data-lucide="download" class="w-4 h-4"></i>
            Ekspor CSV
        </a>
    </form>
</div>

<!-- 4 Executive KPI Cards -->
<section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex items-start justify-between">
        <div>
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Armada</p>
            <p class="text-3xl font-extrabold text-slate-900 mt-1">{{ $totalVehicles }}</p>
            <p class="text-xs font-medium text-emerald-600 mt-1">{{ $availableVehicles }} unit siap operasi</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
            <i data-lucide="car" class="w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex items-start justify-between">
        <div>
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Perlu Persetujuan Admin</p>
            <p class="text-3xl font-extrabold {{ $actionablePending > 0 ? 'text-amber-600' : 'text-slate-900' }} mt-1">{{ $actionablePending }}</p>
            <p class="text-xs text-slate-500 mt-1">{{ $headPending }} menunggu Kadiv</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
            <i data-lucide="clock" class="w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex items-start justify-between">
        <div>
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Peringatan Servis &amp; Dokumen</p>
            <p class="text-3xl font-extrabold {{ $alertCount > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-1">{{ $alertCount }}</p>
            <p class="text-xs text-slate-500 mt-1">{{ $approvedBookings }} unit sedang bertugas</p>
        </div>
        <div class="w-11 h-11 rounded-xl {{ $alertCount > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center">
            <i data-lucide="wrench" class="w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex items-start justify-between">
        <div>
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Utilisasi ({{ $selectedMonth }})</p>
            <p class="text-3xl font-extrabold text-slate-900 mt-1">{{ $avgUtilization }}%</p>
            <p class="text-xs text-slate-500 mt-1">Rata-rata dari 220 jam/unit</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
            <i data-lucide="trending-up" class="w-5 h-5"></i>
        </div>
    </div>
</section>

<!-- Preventive Maintenance & Document Expiry Alert Panel -->
@if($maintenanceAlerts->isNotEmpty())
<section class="bg-amber-50/70 border border-amber-200 rounded-2xl p-5 shadow-sm space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                <i data-lucide="shield-alert" class="w-5 h-5"></i>
            </div>
            <div>
                <h2 class="text-sm font-bold text-slate-900">Peringatan Perawatan &amp; Dokumen Armada ({{ $maintenanceAlerts->count() }} Unit)</h2>
                <p class="text-xs text-slate-600">Unit melewati interval servis odometer atau masa berlaku STNK / KIR / Asuransi &le; 30 hari.</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
        @foreach($maintenanceAlerts as $alert)
        <div class="bg-white rounded-xl border {{ $alert['severity'] === 'critical' ? 'border-rose-200' : 'border-amber-200' }} p-3.5 flex flex-col justify-between gap-2.5">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-slate-900 text-white">{{ $alert['plate_number'] }}</span>
                    <span class="text-[11px] font-semibold text-slate-500">{{ $alert['branch_code'] }} &bull; {{ $alert['vehicle_name'] }}</span>
                </div>

                @if($alert['is_service_due'])
                    <p class="text-xs font-semibold text-rose-700">
                        Servis Jatuh Tempo: +{{ number_format($alert['km_since_service']) }} km sejak servis terakhir (interval {{ number_format($alert['service_interval_km']) }} km)
                    </p>
                @endif

                @foreach($alert['expiring_documents'] as $doc)
                    <p class="text-xs {{ $doc['is_expired'] ? 'text-rose-700 font-semibold' : 'text-amber-700 font-medium' }}">
                        {{ $doc['document'] }}: {{ $doc['expiry_date'] }}
                        ({{ $doc['is_expired'] ? 'Kedaluwarsa '.abs($doc['days_remaining']).' hari lalu' : $doc['days_remaining'].' hari lagi' }})
                    </p>
                @endforeach
            </div>

            <div class="flex justify-end">
                <button type="button"
                        onclick="openMaintenanceModal('{{ route('admin.vehicles.maintenance.store', $alert['vehicle_id']) }}', '{{ $alert['plate_number'] }}', {{ $alert['current_odometer'] }})"
                        class="inline-flex items-center gap-1 text-xs font-semibold bg-slate-900 hover:bg-blue-700 text-white px-3 py-1.5 rounded-lg transition">
                    <i data-lucide="wrench" class="w-3.5 h-3.5"></i> Catat Servis
                </button>
            </div>
        </div>
        @endforeach
    </div>
</section>
@endif

<!-- Section Tabs -->
<div class="border-b border-slate-200 flex flex-wrap gap-2">
    <button type="button" onclick="switchAdminTab('bookings', this)"
            class="admin-tab-btn inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 border-blue-600 text-blue-600">
        <i data-lucide="clipboard-check" class="w-4 h-4"></i>
        Persetujuan &amp; Pengembalian
        @if($actionablePending > 0)
            <span class="px-2 py-0.5 text-[11px] rounded-full bg-amber-100 text-amber-800">{{ $actionablePending }}</span>
        @endif
    </button>
    <button type="button" onclick="switchAdminTab('reports', this)"
            class="admin-tab-btn inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800">
        <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
        Analitik Cost/KM &amp; Utilisasi
    </button>
    <button type="button" onclick="switchAdminTab('vehicles', this)"
            class="admin-tab-btn inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800">
        <i data-lucide="truck" class="w-4 h-4"></i>
        Master Armada ({{ $totalVehicles }}) &amp; Driver ({{ $drivers->count() }})
    </button>
</div>

<!-- TAB 1: BOOKINGS APPROVAL & RETURN -->
<section id="tab-bookings" class="admin-tab-panel bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-bold text-slate-900">Daftar Transaksi Peminjaman</h2>
        <div class="flex flex-wrap gap-1.5">
            <button type="button" onclick="filterAdminRows('all', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white">Semua</button>
            <button type="button" onclick="filterAdminRows('pending_admin_group', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Siap Disetujui</button>
            <button type="button" onclick="filterAdminRows('pending_head_approval', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Menunggu Kadiv</button>
            <button type="button" onclick="filterAdminRows('approved', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Approved</button>
            <button type="button" onclick="filterAdminRows('completed', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Completed</button>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left border-collapse min-w-[880px]">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">Kode / Cabang</th>
                    <th class="px-6 py-3.5 font-semibold">Pemohon / Divisi</th>
                    <th class="px-6 py-3.5 font-semibold">Kendaraan &amp; Pengemudi</th>
                    <th class="px-6 py-3.5 font-semibold">Jadwal &amp; Tujuan</th>
                    <th class="px-6 py-3.5 font-semibold">Status</th>
                    <th class="px-6 py-3.5 font-semibold text-right">Aksi Admin</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($bookings as $booking)
                @php
                    $badgeMap = [
                        'pending'                => 'bg-amber-50 text-amber-700 border-amber-200',
                        'pending_head_approval'  => 'bg-orange-50 text-orange-700 border-orange-200',
                        'pending_admin_approval' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                        'approved'               => 'bg-blue-50 text-blue-700 border-blue-200',
                        'completed'              => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'rejected'               => 'bg-rose-50 text-rose-700 border-rose-200',
                        'cancelled'              => 'bg-slate-100 text-slate-600 border-slate-200',
                    ];
                    $canAdminDecide = in_array($booking->status, ['pending', 'pending_admin_approval'], true);
                @endphp
                <tr class="adm-booking-row hover:bg-slate-50/80 transition-colors" data-status="{{ $booking->status }}">
                    <td class="px-6 py-4">
                        <span class="font-mono text-xs font-semibold text-slate-800">{{ $booking->booking_code }}</span>
                        @if($booking->branch)
                            <span class="block text-[11px] font-semibold text-slate-400">{{ $booking->branch->code }} — {{ $booking->branch->city }}</span>
                        @endif
                    </td>
                    <td class="px-6 py-4">
                        <span class="font-semibold text-slate-900 text-xs">{{ $booking->user->name }}</span>
                        <span class="block text-[11px] text-slate-500">{{ $booking->division->code }} — {{ $booking->division->name }}</span>
                    </td>
                    <td class="px-6 py-4">
                        <span class="font-mono text-xs font-bold text-slate-900">{{ $booking->vehicle->plate_number }}</span>
                        <span class="block text-[11px] text-slate-500">KM {{ number_format($booking->vehicle->current_odometer) }}</span>
                        <span class="block text-[11px] text-cyan-700">{{ $booking->driver_name }}</span>
                    </td>
                    <td class="px-6 py-4 text-xs">
                        <span class="font-medium text-slate-800">{{ $booking->start_time->format('d M H:i') }} – {{ $booking->end_time->format('d M H:i') }}</span>
                        <span class="block text-slate-500 truncate max-w-[220px]">{{ $booking->destination }}</span>
                    </td>
                    <td class="px-6 py-4">
                        <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold uppercase border {{ $badgeMap[$booking->status] ?? 'bg-slate-100' }}">
                            {{ $booking->status }}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        @if($canAdminDecide)
                            <div class="inline-flex items-center gap-2">
                                <form method="POST" action="{{ route('admin.bookings.approve', $booking) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors">
                                        <i data-lucide="check" class="w-3.5 h-3.5"></i> Setujui
                                    </button>
                                </form>
                                <button type="button"
                                        onclick="openRejectModal('{{ route('admin.bookings.reject', $booking) }}', '{{ $booking->booking_code }}', '{{ addslashes($booking->destination) }}')"
                                        class="inline-flex items-center gap-1 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors">
                                    <i data-lucide="x" class="w-3.5 h-3.5"></i> Tolak
                                </button>
                            </div>
                        @elseif($booking->status === 'pending_head_approval')
                            <span class="text-xs font-medium text-amber-700">Menunggu Kadiv</span>
                        @elseif($booking->status === 'approved')
                            <button type="button"
                                    onclick="openReturnModal('{{ route('admin.bookings.return', $booking) }}', '{{ $booking->booking_code }}', '{{ $booking->vehicle->plate_number }}', {{ $booking->vehicle->current_odometer }})"
                                    class="inline-flex items-center gap-1.5 bg-blue-600 hover:bg-blue-700 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold shadow-sm transition-colors">
                                <i data-lucide="corner-down-left" class="w-3.5 h-3.5"></i> Catat Kembali
                            </button>
                        @elseif($booking->returnLog)
                            <div class="text-right">
                                <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg">
                                    +{{ number_format($booking->returnLog->distance_km) }} km
                                </span>
                                @if($booking->returnLog->totalOperationalCost() > 0)
                                    <span class="block text-[11px] text-slate-500 mt-0.5">
                                        Rp {{ number_format($booking->returnLog->totalOperationalCost(), 0, ',', '.') }}
                                    </span>
                                @endif
                            </div>
                        @else
                            <span class="text-xs text-slate-400">Selesai</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-10 text-center text-slate-500">Belum ada transaksi peminjaman.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- TAB 2: ANALYTICS, COST PER KM & CROSS-BRANCH REPORTS -->
<section id="tab-reports" class="admin-tab-panel hidden space-y-6">
    @if($currentUser->isSuperAdmin() && $branchComparisonReport->isNotEmpty())
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Perbandingan Utilisasi &amp; Cost per KM Lintas Cabang ({{ $selectedMonth }})</h2>
                <p class="text-xs text-slate-500">Evaluasi strategis alokasi unit antar 5 cabang nasional (khusus Super Admin).</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left min-w-[760px]">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-y border-slate-200">
                    <tr>
                        <th class="py-2.5 px-3">Cabang</th>
                        <th class="py-2.5 px-3 text-right">Armada</th>
                        <th class="py-2.5 px-3 text-right">Booking</th>
                        <th class="py-2.5 px-3 text-right">Jarak (KM)</th>
                        <th class="py-2.5 px-3 text-right">Cost / KM</th>
                        <th class="py-2.5 px-3 text-right">Rata-rata Utilisasi</th>
                        <th class="py-2.5 px-3">Rekomendasi Cabang</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($branchComparisonReport as $bRow)
                    <tr>
                        <td class="py-2.5 px-3 font-semibold text-slate-900">{{ $bRow['branch_code'] }} — {{ $bRow['branch_name'] }}</td>
                        <td class="py-2.5 px-3 text-right">{{ $bRow['total_vehicles'] }} unit</td>
                        <td class="py-2.5 px-3 text-right font-semibold">{{ $bRow['total_bookings'] }}</td>
                        <td class="py-2.5 px-3 text-right">{{ number_format($bRow['total_distance_km']) }}</td>
                        <td class="py-2.5 px-3 text-right font-mono text-xs">Rp {{ number_format($bRow['cost_per_km'], 0, ',', '.') }}</td>
                        <td class="py-2.5 px-3 text-right font-bold">{{ $bRow['avg_utilization_percent'] }}%</td>
                        <td class="py-2.5 px-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $bRow['recommendation'] === 'Kandidat Tambah Unit' ? 'bg-rose-100 text-rose-800' : ($bRow['recommendation'] === 'Optimal' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800') }}">
                                {{ $bRow['recommendation'] }}
                            </span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Division Chart & Cost per KM Table -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
            <div>
                <h2 class="text-base font-bold text-slate-900">Pemakaian &amp; Cost per KM per Divisi ({{ $selectedMonth }})</h2>
                <p class="text-xs text-slate-500">Mencakup seluruh divisi termasuk divisi dengan 0 peminjaman.</p>
            </div>
            <div class="relative h-60">
                <canvas id="divisionUsageChart"></canvas>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-y border-slate-200">
                        <tr>
                            <th class="py-2.5 px-3">Divisi</th>
                            <th class="py-2.5 px-3 text-right">Booking</th>
                            <th class="py-2.5 px-3 text-right">Jam</th>
                            <th class="py-2.5 px-3 text-right">KM</th>
                            <th class="py-2.5 px-3 text-right">Cost / KM</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($divisionReport as $row)
                        <tr>
                            <td class="py-2.5 px-3 font-medium text-slate-800 text-xs">{{ $row['division_code'] }} — {{ $row['division_name'] }}</td>
                            <td class="py-2.5 px-3 text-right font-semibold text-xs">{{ $row['total_bookings'] }}</td>
                            <td class="py-2.5 px-3 text-right text-xs">{{ $row['total_hours'] }}</td>
                            <td class="py-2.5 px-3 text-right text-xs">{{ number_format($row['total_distance_km']) }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-xs">Rp {{ number_format($row['cost_per_km'], 0, ',', '.') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Utilization Table with Cost per KM & Decision Badge -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
            <div>
                <h2 class="text-base font-bold text-slate-900">Utilisasi, Cost per KM &amp; Rekomendasi Unit ({{ $selectedMonth }})</h2>
                <p class="text-xs text-slate-500">&gt;85%: Kandidat Tambah Unit &bull; 25–85%: Optimal &bull; &lt;25%: Kandidat Relokasi Cabang</p>
            </div>
            <div class="overflow-x-auto max-h-[480px] overflow-y-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-y border-slate-200 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">Unit</th>
                            <th class="py-2.5 px-3 text-right">Cost / KM</th>
                            <th class="py-2.5 px-3 w-48">Utilisasi &amp; Keputusan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($utilizationReport as $row)
                        @php
                            $barWidth = min(100, $row['utilization_percent']);
                            $recBadge = match($row['recommendation']) {
                                'Kandidat Tambah Unit' => 'bg-rose-100 text-rose-800',
                                'Optimal' => 'bg-emerald-100 text-emerald-800',
                                default => 'bg-amber-100 text-amber-800',
                            };
                        @endphp
                        <tr>
                            <td class="py-2.5 px-3">
                                <span class="font-mono text-xs font-bold text-slate-900">{{ $row['plate_number'] }}</span>
                                <span class="text-[10px] font-semibold text-slate-400">({{ $row['branch_code'] }})</span>
                                <span class="block text-xs text-slate-500">{{ $row['vehicle_name'] }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-right">
                                <span class="font-mono text-xs font-semibold text-slate-800">Rp {{ number_format($row['cost_per_km'], 0, ',', '.') }}</span>
                                <span class="block text-[10px] text-slate-400">{{ number_format($row['total_distance_km']) }} km &bull; {{ $row['used_hours'] }} jam</span>
                            </td>
                            <td class="py-2.5 px-3 space-y-1">
                                <div class="flex items-center justify-between gap-1 text-xs font-semibold">
                                    <span class="text-slate-700">{{ $row['utilization_percent'] }}%</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $recBadge }}">
                                        {{ $row['recommendation'] }}
                                    </span>
                                </div>
                                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full {{ $row['utilization_percent'] > 85 ? 'bg-rose-500' : ($row['utilization_percent'] >= 25 ? 'bg-emerald-500' : 'bg-amber-400') }}"
                                         style="width: {{ $barWidth }}%"></div>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- TAB 3: MASTER FLEET & DRIVER POOL -->
<section id="tab-vehicles" class="admin-tab-panel hidden space-y-6">
    <!-- Add Vehicle Form -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
        <h2 class="text-base font-bold text-slate-900">Tambah Unit Kendaraan Baru</h2>
        <form method="POST" action="{{ route('admin.vehicles.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            @csrf
            @if($currentUser->isSuperAdmin())
                <select name="branch_id" class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm bg-white">
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                    @endforeach
                </select>
            @endif
            <input type="text" name="plate_number" placeholder="No. Polisi (B 1099 NLG)" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="text" name="name" placeholder="Nama / Model Unit" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <select name="type" class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm bg-white">
                <option value="mobil_dinas">Mobil Dinas</option>
                <option value="van_logistik">Van Logistik</option>
            </select>
            <input type="text" name="brand" placeholder="Merek (Toyota, Daihatsu...)" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="year" placeholder="Tahun" value="2025" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="capacity" placeholder="Kapasitas" value="7" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="current_odometer" placeholder="Odometer Awal (KM)" value="0" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="service_interval_km" placeholder="Interval Servis (KM)" value="10000" class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <div>
                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">STNK Berlaku s.d.</label>
                <input type="date" name="stnk_expiry" class="w-full border border-slate-300 rounded-xl px-3 py-1.5 text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">KIR Berlaku s.d. (Van)</label>
                <input type="date" name="kir_expiry" class="w-full border border-slate-300 rounded-xl px-3 py-1.5 text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Asuransi Berlaku s.d.</label>
                <input type="date" name="insurance_expiry" class="w-full border border-slate-300 rounded-xl px-3 py-1.5 text-xs">
            </div>
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 bg-slate-900 hover:bg-blue-700 text-white rounded-xl px-4 py-2 text-sm font-semibold transition-colors">
                <i data-lucide="plus" class="w-4 h-4"></i> Tambah Unit
            </button>
        </form>
    </div>

    <!-- Master Fleet Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-base font-bold text-slate-900">Inventaris Armada Operasional ({{ $totalVehicles }} Unit)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left min-w-[860px]">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3.5">No. Polisi / Cabang</th>
                        <th class="px-6 py-3.5">Unit &amp; Jenis</th>
                        <th class="px-6 py-3.5 text-right">Odometer / Servis</th>
                        <th class="px-6 py-3.5">Dokumen (STNK/KIR)</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Aksi &amp; Servis</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($vehicles as $vehicle)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-6 py-3.5">
                            <span class="font-mono text-xs font-bold text-slate-900">{{ $vehicle->plate_number }}</span>
                            <span class="block text-[11px] text-slate-400">{{ $vehicle->branch?->code ?? '-' }} — {{ $vehicle->branch?->city ?? '-' }}</span>
                        </td>
                        <td class="px-6 py-3.5">
                            <span class="font-medium text-slate-800 text-xs">{{ $vehicle->name }} ({{ $vehicle->year }})</span>
                            <span class="block text-[11px] text-slate-500">{{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas' : 'Van Logistik' }}</span>
                        </td>
                        <td class="px-6 py-3.5 text-right font-mono text-xs">
                            <span>{{ number_format($vehicle->current_odometer) }} km</span>
                            <span class="block text-[10px] {{ $vehicle->isServiceDue() ? 'text-rose-600 font-bold' : 'text-slate-400' }}">
                                Servis: {{ number_format($vehicle->last_service_odometer ?? 0) }} km
                            </span>
                        </td>
                        <td class="px-6 py-3.5 text-xs text-slate-600">
                            <span>STNK: {{ $vehicle->stnk_expiry?->format('d M Y') ?? '—' }}</span>
                            @if($vehicle->kir_expiry)
                                <span class="block text-[11px] text-slate-400">KIR: {{ $vehicle->kir_expiry->format('d M Y') }}</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase {{ $vehicle->status === 'available' ? 'bg-emerald-50 text-emerald-700' : ($vehicle->status === 'maintenance' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600') }}">
                                {{ $vehicle->status }}
                            </span>
                        </td>
                        <td class="px-6 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button"
                                        onclick="openMaintenanceModal('{{ route('admin.vehicles.maintenance.store', $vehicle) }}', '{{ $vehicle->plate_number }}', {{ $vehicle->current_odometer }})"
                                        class="border border-slate-300 hover:bg-slate-100 text-slate-700 px-2.5 py-1 rounded-lg text-xs font-semibold">
                                    Servis
                                </button>
                                <form method="POST" action="{{ route('admin.vehicles.status', $vehicle) }}" class="inline-flex items-center gap-1">
                                    @csrf @method('PATCH')
                                    <select name="status" class="border border-slate-300 rounded-lg px-2 py-1 text-xs bg-white">
                                        <option value="available" @selected($vehicle->status === 'available')>Available</option>
                                        <option value="maintenance" @selected($vehicle->status === 'maintenance')>Maintenance</option>
                                        <option value="inactive" @selected($vehicle->status === 'inactive')>Inactive</option>
                                    </select>
                                    <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white px-2.5 py-1 rounded-lg text-xs font-semibold">Simpan</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Master Driver Pool -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
        <div>
            <h2 class="text-base font-bold text-slate-900">Master Pengemudi Pool ({{ $drivers->count() }} Pengemudi)</h2>
            <p class="text-xs text-slate-500">Kelola pengemudi resmi cabang beserta validasi golongan &amp; masa berlaku SIM.</p>
        </div>

        <form method="POST" action="{{ route('admin.drivers.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 bg-slate-50 p-4 rounded-xl border border-slate-200">
            @csrf
            @if($currentUser->isSuperAdmin())
                <select name="branch_id" class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                    @endforeach
                </select>
            @endif
            <select name="division_id" class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
                @foreach($divisions as $div)
                    <option value="{{ $div->id }}">{{ $div->code }} — {{ $div->name }}</option>
                @endforeach
            </select>
            <input type="text" name="employee_code" placeholder="NIK Pengemudi (DRV-010)" required class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
            <input type="text" name="name" placeholder="Nama Lengkap Pengemudi" required class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
            <input type="email" name="email" placeholder="email.driver@nusantaralogistik.co.id" required class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
            <input type="text" name="phone" placeholder="No. WhatsApp (0812...)" class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
            <input type="text" name="license_number" placeholder="Nomor SIM" required class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
            <select name="license_type" class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
                <option value="SIM_A">SIM A (Mobil Dinas)</option>
                <option value="SIM_B1" selected>SIM B1 (Mobil Dinas &amp; Van Logistik)</option>
                <option value="SIM_B2">SIM B2 (Seluruh Armada)</option>
            </select>
            <input type="date" name="license_expiry" required class="border border-slate-300 rounded-xl px-3 py-2 text-xs bg-white">
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 bg-cyan-700 hover:bg-cyan-800 text-white rounded-xl px-4 py-2 text-xs font-semibold">
                <i data-lucide="user-plus" class="w-4 h-4"></i> Daftarkan Pengemudi
            </button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left min-w-[680px]">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-y border-slate-200">
                    <tr>
                        <th class="py-2.5 px-4">Nama &amp; NIK</th>
                        <th class="py-2.5 px-4">Cabang</th>
                        <th class="py-2.5 px-4">Golongan &amp; No. SIM</th>
                        <th class="py-2.5 px-4">Masa Berlaku SIM</th>
                        <th class="py-2.5 px-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($drivers as $drv)
                    <tr>
                        <td class="py-3 px-4">
                            <span class="font-semibold text-xs text-slate-900">{{ $drv->user?->name }}</span>
                            <span class="block text-[11px] text-slate-500">{{ $drv->user?->employee_code }} &bull; {{ $drv->user?->email }}</span>
                        </td>
                        <td class="py-3 px-4 text-xs">{{ $drv->branch?->code ?? '-' }}</td>
                        <td class="py-3 px-4 font-mono text-xs font-semibold">{{ $drv->license_type }} &bull; {{ $drv->license_number }}</td>
                        <td class="py-3 px-4 text-xs">{{ $drv->license_expiry->format('d M Y') }}</td>
                        <td class="py-3 px-4">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase {{ $drv->status === 'available' ? 'bg-emerald-50 text-emerald-700' : ($drv->status === 'on_duty' ? 'bg-cyan-50 text-cyan-700' : 'bg-slate-100 text-slate-600') }}">
                                {{ $drv->status }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="py-6 text-center text-xs text-slate-400">Belum ada pengemudi pool terdaftar.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Modal Tolak Pengajuan -->
<div id="rejectModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Tolak Pengajuan</h3>
            <button type="button" onclick="closeModal('rejectModal')" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <p id="rejectModalInfo" class="text-xs text-slate-500"></p>
        <form id="rejectModalForm" method="POST" action="" class="space-y-4">
            @csrf @method('PATCH')
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Alasan Penolakan (Wajib)</label>
                <textarea name="rejection_reason" rows="3" required
                          placeholder="Tuliskan alasan penolakan pengajuan..."
                          class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-rose-500 focus:outline-none"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal('rejectModal')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold">Konfirmasi Tolak</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Catat Pengembalian (dengan Biaya Operasional Perjalanan) -->
<div id="returnModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Catat Pengembalian &amp; Biaya Perjalanan</h3>
            <button type="button" onclick="closeModal('returnModal')" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <p id="returnModalInfo" class="text-xs text-slate-500"></p>
        <form id="returnModalForm" method="POST" action="" class="space-y-3.5">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Odometer Akhir (KM)</label>
                <input id="returnOdometerInput" type="number" name="end_odometer" required
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Level BBM</label>
                    <select name="fuel_level" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 text-sm bg-white">
                        <option value="full">Penuh (Full)</option>
                        <option value="three_quarters">3/4 Tangki</option>
                        <option value="half">1/2 Tangki</option>
                        <option value="quarter">1/4 Tangki</option>
                        <option value="empty">Kosong</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kondisi Fisik</label>
                    <select name="condition_status" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 text-sm bg-white">
                        <option value="good">Baik</option>
                        <option value="minor_damage">Rusak Ringan</option>
                        <option value="major_damage">Rusak Berat</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Biaya BBM (Rp)</label>
                    <input type="number" name="fuel_cost" value="0" min="0" step="1000" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Biaya Tol (Rp)</label>
                    <input type="number" name="toll_cost" value="0" min="0" step="1000" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Biaya Lain (Rp)</label>
                    <input type="number" name="other_cost" value="0" min="0" step="1000" class="w-full border border-slate-300 rounded-xl px-3 py-2 text-xs">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Catatan Kondisi (Opsional)</label>
                <input type="text" name="notes" placeholder="Contoh: Unit bersih, struk tol terlampir"
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('returnModal')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Simpan Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Catat Servis Preventif -->
<div id="maintenanceModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Catat Servis Berkala</h3>
            <button type="button" onclick="closeModal('maintenanceModal')" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <p id="maintenanceModalInfo" class="text-xs text-slate-500"></p>
        <form id="maintenanceModalForm" method="POST" action="" class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Servis</label>
                    <input type="date" name="service_date" value="{{ now()->format('Y-m-d') }}" required
                           class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Odometer Servis (KM)</label>
                    <input id="maintenanceOdoInput" type="number" name="odometer_at_service" required
                           class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Biaya Servis (Rp)</label>
                <input type="number" name="cost" value="850000" min="0" step="1000" required
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Rincian Pekerjaan</label>
                <input type="text" name="description" required placeholder="Ganti oli mesin, filter udara & pengecekan rem"
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-700">
                <input type="checkbox" name="restore_available" value="1" checked class="rounded border-slate-300">
                <span>Kembalikan status kendaraan ke Available setelah servis</span>
            </label>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('maintenanceModal')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-blue-700 text-white text-sm font-semibold">Simpan Servis</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const divisionData = @json($divisionReport->values());
    let chartInitialized = false;

    function switchAdminTab(tabName, btn) {
        document.querySelectorAll('.admin-tab-panel').forEach(p => p.classList.add('hidden'));
        document.getElementById('tab-' + tabName).classList.remove('hidden');

        document.querySelectorAll('.admin-tab-btn').forEach(b => {
            b.classList.remove('border-blue-600', 'text-blue-600');
            b.classList.add('border-transparent', 'text-slate-500');
        });
        btn.classList.remove('border-transparent', 'text-slate-500');
        btn.classList.add('border-blue-600', 'text-blue-600');

        if (tabName === 'reports' && !chartInitialized && window.Chart) {
            chartInitialized = true;
            const ctx = document.getElementById('divisionUsageChart').getContext('2d');
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: divisionData.map(d => d.division_code),
                    datasets: [{
                        label: 'Total Durasi (Jam)',
                        data: divisionData.map(d => d.total_hours),
                        backgroundColor: ['#2563eb', '#0d9488', '#d97706', '#64748b'],
                        borderRadius: 8
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true } }
                }
            });
        }
    }

    function filterAdminRows(status, btn) {
        document.querySelectorAll('.adm-filter-btn').forEach(b => {
            b.className = 'adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200';
        });
        btn.className = 'adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white';

        document.querySelectorAll('.adm-booking-row').forEach(row => {
            const rowStatus = row.dataset.status;
            const visible = status === 'all'
                || (status === 'pending_admin_group' && ['pending', 'pending_admin_approval'].includes(rowStatus))
                || rowStatus === status;
            row.style.display = visible ? '' : 'none';
        });
    }

    function openRejectModal(actionUrl, code, destination) {
        document.getElementById('rejectModalForm').action = actionUrl;
        document.getElementById('rejectModalInfo').textContent = `${code} — Tujuan: ${destination}`;
        document.getElementById('rejectModal').classList.remove('hidden');
    }

    function openReturnModal(actionUrl, code, plate, currentOdo) {
        document.getElementById('returnModalForm').action = actionUrl;
        document.getElementById('returnModalInfo').textContent = `${code} | ${plate} (Odometer saat ini: ${currentOdo.toLocaleString('id-ID')} km)`;
        const input = document.getElementById('returnOdometerInput');
        input.min = String(currentOdo);
        input.value = String(currentOdo + 25);
        document.getElementById('returnModal').classList.remove('hidden');
    }

    function openMaintenanceModal(actionUrl, plate, currentOdo) {
        document.getElementById('maintenanceModalForm').action = actionUrl;
        document.getElementById('maintenanceModalInfo').textContent = `Unit: ${plate} (Odometer tercatat: ${currentOdo.toLocaleString('id-ID')} km)`;
        document.getElementById('maintenanceOdoInput').value = String(currentOdo);
        document.getElementById('maintenanceModal').classList.remove('hidden');
    }

    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
    }
</script>
@endpush
