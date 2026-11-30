@extends('layouts.app')

@section('title', 'Dashboard Administrator Armada')

@push('head')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
@endpush

@section('content')
@php
    $totalVehicles     = $vehicles->count();
    $availableVehicles = $vehicles->where('status', 'available')->count();
    $pendingBookings   = $bookings->where('status', 'pending')->count();
    $approvedBookings  = $bookings->where('status', 'approved')->count();
    $avgUtilization    = $utilizationReport->count() > 0
        ? round($utilizationReport->avg('utilization_percent'), 2)
        : 0;
@endphp

<!-- Top Header & Period Filter -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Dashboard Administrator Armada</h1>
        <p class="text-sm text-slate-500 mt-0.5">Monitoring persetujuan, pengembalian odometer, utilisasi armada, dan master unit.</p>
    </div>

    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-center gap-2">
        <input type="month" name="month" value="{{ $selectedMonth }}"
               class="bg-white border border-slate-300 rounded-xl px-3.5 py-2 text-sm font-medium text-slate-700 focus:ring-2 focus:ring-blue-500 focus:outline-none">
        <button type="submit"
                class="inline-flex items-center gap-1.5 bg-slate-900 hover:bg-slate-800 text-white px-4 py-2 rounded-xl text-sm font-semibold transition-colors">
            <i data-lucide="filter" class="w-4 h-4"></i>
            Filter
        </button>
        <a href="{{ route('admin.reports.export', ['month' => $selectedMonth]) }}"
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
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Perlu Persetujuan</p>
            <p class="text-3xl font-extrabold {{ $pendingBookings > 0 ? 'text-amber-600' : 'text-slate-900' }} mt-1">{{ $pendingBookings }}</p>
            <p class="text-xs text-slate-500 mt-1">Pengajuan status pending</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
            <i data-lucide="clock" class="w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex items-start justify-between">
        <div>
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Sedang Digunakan</p>
            <p class="text-3xl font-extrabold text-blue-600 mt-1">{{ $approvedBookings }}</p>
            <p class="text-xs text-slate-500 mt-1">Menunggu catat pengembalian</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
            <i data-lucide="navigation" class="w-5 h-5"></i>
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

<!-- Section Tabs -->
<div class="border-b border-slate-200 flex flex-wrap gap-2">
    <button type="button" onclick="switchAdminTab('bookings', this)"
            class="admin-tab-btn inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 border-blue-600 text-blue-600">
        <i data-lucide="clipboard-check" class="w-4 h-4"></i>
        Persetujuan &amp; Pengembalian
        @if($pendingBookings > 0)
            <span class="px-2 py-0.5 text-[11px] rounded-full bg-amber-100 text-amber-800">{{ $pendingBookings }}</span>
        @endif
    </button>
    <button type="button" onclick="switchAdminTab('reports', this)"
            class="admin-tab-btn inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800">
        <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
        Laporan Divisi &amp; Utilisasi
    </button>
    <button type="button" onclick="switchAdminTab('vehicles', this)"
            class="admin-tab-btn inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800">
        <i data-lucide="truck" class="w-4 h-4"></i>
        Master Armada ({{ $totalVehicles }})
    </button>
</div>

<!-- TAB 1: BOOKINGS APPROVAL & RETURN -->
<section id="tab-bookings" class="admin-tab-panel bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-bold text-slate-900">Daftar Transaksi Peminjaman</h2>
        <div class="flex flex-wrap gap-1.5">
            <button type="button" onclick="filterAdminRows('all', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white">Semua</button>
            <button type="button" onclick="filterAdminRows('pending', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Pending</button>
            <button type="button" onclick="filterAdminRows('approved', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Approved</button>
            <button type="button" onclick="filterAdminRows('completed', this)" class="adm-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Completed</button>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left border-collapse min-w-[820px]">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">Kode</th>
                    <th class="px-6 py-3.5 font-semibold">Pemohon / Divisi</th>
                    <th class="px-6 py-3.5 font-semibold">Kendaraan</th>
                    <th class="px-6 py-3.5 font-semibold">Jadwal &amp; Tujuan</th>
                    <th class="px-6 py-3.5 font-semibold">Status</th>
                    <th class="px-6 py-3.5 font-semibold text-right">Aksi Admin</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($bookings as $booking)
                @php
                    $badgeMap = [
                        'pending'   => 'bg-amber-50 text-amber-700 border-amber-200',
                        'approved'  => 'bg-blue-50 text-blue-700 border-blue-200',
                        'completed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'rejected'  => 'bg-rose-50 text-rose-700 border-rose-200',
                        'cancelled' => 'bg-slate-100 text-slate-600 border-slate-200',
                    ];
                @endphp
                <tr class="adm-booking-row hover:bg-slate-50/80 transition-colors" data-status="{{ $booking->status }}">
                    <td class="px-6 py-4 font-mono text-xs font-semibold text-slate-800">{{ $booking->booking_code }}</td>
                    <td class="px-6 py-4">
                        <span class="font-semibold text-slate-900 text-xs">{{ $booking->user->name }}</span>
                        <span class="block text-[11px] text-slate-500">{{ $booking->division->code }} — {{ $booking->division->name }}</span>
                    </td>
                    <td class="px-6 py-4">
                        <span class="font-mono text-xs font-bold text-slate-900">{{ $booking->vehicle->plate_number }}</span>
                        <span class="block text-[11px] text-slate-500">KM {{ number_format($booking->vehicle->current_odometer) }}</span>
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
                        @if($booking->status === 'pending')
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
                        @elseif($booking->status === 'approved')
                            <button type="button"
                                    onclick="openReturnModal('{{ route('admin.bookings.return', $booking) }}', '{{ $booking->booking_code }}', '{{ $booking->vehicle->plate_number }}', {{ $booking->vehicle->current_odometer }})"
                                    class="inline-flex items-center gap-1.5 bg-blue-600 hover:bg-blue-700 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold shadow-sm transition-colors">
                                <i data-lucide="corner-down-left" class="w-3.5 h-3.5"></i> Catat Kembali
                            </button>
                        @elseif($booking->returnLog)
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg">
                                +{{ number_format($booking->returnLog->distance_km) }} km
                            </span>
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

<!-- TAB 2: ANALYTICS & REPORTS -->
<section id="tab-reports" class="admin-tab-panel hidden space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Division Chart & Table -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
            <div>
                <h2 class="text-base font-bold text-slate-900">Pemakaian Armada per Divisi ({{ $selectedMonth }})</h2>
                <p class="text-xs text-slate-500">Mencakup seluruh divisi termasuk divisi dengan 0 peminjaman.</p>
            </div>
            <div class="relative h-64">
                <canvas id="divisionUsageChart"></canvas>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-y border-slate-200">
                        <tr>
                            <th class="py-2.5 px-3">Divisi</th>
                            <th class="py-2.5 px-3 text-right">Frekuensi</th>
                            <th class="py-2.5 px-3 text-right">Durasi (Jam)</th>
                            <th class="py-2.5 px-3 text-right">Jarak (KM)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($divisionReport as $row)
                        <tr>
                            <td class="py-2.5 px-3 font-medium text-slate-800">{{ $row['division_code'] }} — {{ $row['division_name'] }}</td>
                            <td class="py-2.5 px-3 text-right font-semibold">{{ $row['total_bookings'] }}</td>
                            <td class="py-2.5 px-3 text-right">{{ $row['total_hours'] }}</td>
                            <td class="py-2.5 px-3 text-right">{{ number_format($row['total_distance_km']) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Utilization Table with Progress Bars -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
            <div>
                <h2 class="text-base font-bold text-slate-900">Rasio Utilisasi per Kendaraan ({{ $selectedMonth }})</h2>
                <p class="text-xs text-slate-500">Dihitung terhadap kapasitas standar 220 jam operasional/bulan.</p>
            </div>
            <div class="overflow-x-auto max-h-[460px] overflow-y-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-y border-slate-200 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">Unit</th>
                            <th class="py-2.5 px-3 text-right">Jam Pakai</th>
                            <th class="py-2.5 px-3 w-44">Utilisasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($utilizationReport as $row)
                        @php $barWidth = min(100, $row['utilization_percent']); @endphp
                        <tr>
                            <td class="py-2.5 px-3">
                                <span class="font-mono text-xs font-bold text-slate-900">{{ $row['plate_number'] }}</span>
                                <span class="block text-xs text-slate-500">{{ $row['vehicle_name'] }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-right text-xs font-medium text-slate-700">{{ $row['used_hours'] }} jam</td>
                            <td class="py-2.5 px-3">
                                <div class="flex items-center justify-between text-xs font-semibold mb-1">
                                    <span class="text-slate-700">{{ $row['utilization_percent'] }}%</span>
                                </div>
                                <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full {{ $row['utilization_percent'] >= 60 ? 'bg-emerald-500' : ($row['utilization_percent'] > 0 ? 'bg-blue-600' : 'bg-slate-300') }}"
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

<!-- TAB 3: MASTER FLEET -->
<section id="tab-vehicles" class="admin-tab-panel hidden space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
        <h2 class="text-base font-bold text-slate-900">Tambah Unit Kendaraan Baru</h2>
        <form method="POST" action="{{ route('admin.vehicles.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            @csrf
            <input type="text" name="plate_number" placeholder="No. Polisi (B 1099 NLG)" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="text" name="name" placeholder="Nama / Model Unit" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <select name="type" class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm bg-white">
                <option value="mobil_dinas">Mobil Dinas</option>
                <option value="van_logistik">Van Logistik</option>
            </select>
            <input type="text" name="brand" placeholder="Merek (Toyota, Daihatsu...)" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="year" placeholder="Tahun" value="2024" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="capacity" placeholder="Kapasitas Penumpang" value="7" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <input type="number" name="current_odometer" placeholder="Odometer Awal (KM)" value="0" required class="border border-slate-300 rounded-xl px-3.5 py-2 text-sm">
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 bg-slate-900 hover:bg-blue-700 text-white rounded-xl px-4 py-2 text-sm font-semibold transition-colors">
                <i data-lucide="plus" class="w-4 h-4"></i> Tambah Unit
            </button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-base font-bold text-slate-900">Inventaris Armada Operasional ({{ $totalVehicles }} Unit)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left min-w-[700px]">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3.5">No. Polisi</th>
                        <th class="px-6 py-3.5">Unit &amp; Tahun</th>
                        <th class="px-6 py-3.5">Jenis</th>
                        <th class="px-6 py-3.5 text-right">Odometer</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Ubah Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($vehicles as $vehicle)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-6 py-3.5 font-mono text-xs font-bold text-slate-900">{{ $vehicle->plate_number }}</td>
                        <td class="px-6 py-3.5 font-medium text-slate-800">{{ $vehicle->name }} <span class="text-xs text-slate-400">({{ $vehicle->year }})</span></td>
                        <td class="px-6 py-3.5 text-xs">{{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas' : 'Van Logistik' }}</td>
                        <td class="px-6 py-3.5 text-right font-mono text-xs">{{ number_format($vehicle->current_odometer) }} km</td>
                        <td class="px-6 py-3.5">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase {{ $vehicle->status === 'available' ? 'bg-emerald-50 text-emerald-700' : ($vehicle->status === 'maintenance' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600') }}">
                                {{ $vehicle->status }}
                            </span>
                        </td>
                        <td class="px-6 py-3.5 text-right">
                            <form method="POST" action="{{ route('admin.vehicles.status', $vehicle) }}" class="inline-flex items-center gap-1.5">
                                @csrf @method('PATCH')
                                <select name="status" class="border border-slate-300 rounded-lg px-2.5 py-1 text-xs bg-white">
                                    <option value="available" @selected($vehicle->status === 'available')>Available</option>
                                    <option value="maintenance" @selected($vehicle->status === 'maintenance')>Maintenance</option>
                                    <option value="inactive" @selected($vehicle->status === 'inactive')>Inactive</option>
                                </select>
                                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white px-2.5 py-1 rounded-lg text-xs font-semibold">Simpan</button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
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

<!-- Modal Catat Pengembalian -->
<div id="returnModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Catat Pengembalian Kendaraan</h3>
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
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Catatan Kondisi (Opsional)</label>
                <input type="text" name="notes" placeholder="Contoh: Unit bersih, BBM diisi penuh"
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('returnModal')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Simpan Pengembalian</button>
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
            row.style.display = (status === 'all' || row.dataset.status === status) ? '' : 'none';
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

    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
    }
</script>
@endpush
