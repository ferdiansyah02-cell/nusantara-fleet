@extends('layouts.app')

@section('title', 'Portal Karyawan — Peminjaman Kendaraan')

@section('content')
@php
    $pendingCount   = $myBookings->whereIn('status', ['pending', 'pending_head_approval', 'pending_admin_approval'])->count();
    $approvedCount  = $myBookings->where('status', 'approved')->count();
    $completedCount = $myBookings->where('status', 'completed')->count();
@endphp

<!-- Welcome Banner & Personal Stats -->
<section class="bg-gradient-to-r from-slate-900 via-slate-800 to-blue-950 rounded-2xl p-6 text-white shadow-sm">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
        <div class="space-y-1">
            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-300 uppercase tracking-wider">
                <i data-lucide="building-2" class="w-3.5 h-3.5"></i>
                {{ auth()->user()->division->name ?? 'Divisi Operasional' }}
                @if(auth()->user()->branch)
                    &bull; {{ auth()->user()->branch->name }} ({{ auth()->user()->branch->code }})
                @endif
            </span>
            <h1 class="text-2xl font-bold tracking-tight">Halo, {{ auth()->user()->name }}</h1>
            <p class="text-sm text-slate-300">Cek ketersediaan armada &amp; pengemudi cabang Anda secara real-time, lalu ajukan peminjaman dinas.</p>
        </div>
        <div class="grid grid-cols-3 gap-3 shrink-0">
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center backdrop-blur-sm">
                <p class="text-xl font-extrabold text-amber-300">{{ $pendingCount }}</p>
                <p class="text-[11px] text-slate-300">Menunggu</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center backdrop-blur-sm">
                <p class="text-xl font-extrabold text-blue-300">{{ $approvedCount }}</p>
                <p class="text-[11px] text-slate-300">Disetujui</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center backdrop-blur-sm">
                <p class="text-xl font-extrabold text-emerald-300">{{ $completedCount }}</p>
                <p class="text-[11px] text-slate-300">Selesai</p>
            </div>
        </div>
    </div>
</section>

<!-- Step 1: Real-Time Availability Check -->
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                <i data-lucide="calendar-search" class="w-5 h-5"></i>
            </div>
            <div>
                <h2 class="text-base font-bold text-slate-900">1. Cek Ketersediaan Armada Real-Time</h2>
                <p class="text-xs text-slate-500">Jam operasional 07:00 – 20:00 WIB &bull; &le; 6 jam (1 tahap Admin) &bull; &gt; 6 jam / lintas hari (Kadiv &rarr; Admin)</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="setQuickSlot(1, 1, '09:00', '12:00')"
                    class="text-xs px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 font-medium transition">
                Besok 3 Jam (09:00–12:00)
            </button>
            <button type="button" onclick="setQuickSlot(1, 1, '08:00', '17:00')"
                    class="text-xs px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 font-medium transition">
                Besok 9 Jam / Kadiv (08:00–17:00)
            </button>
        </div>
    </div>

    <div class="p-6 space-y-6">
        <form method="GET" action="{{ route('employee.bookings.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-4">
                <label for="searchStart" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal &amp; Jam Mulai</label>
                <input id="searchStart" type="datetime-local" name="start_time" value="{{ $startTime }}" required
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:outline-none">
            </div>
            <div class="md:col-span-4">
                <label for="searchEnd" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal &amp; Jam Selesai</label>
                <input id="searchEnd" type="datetime-local" name="end_time" value="{{ $endTime }}" required
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:outline-none">
            </div>
            <div class="md:col-span-4">
                <button type="submit"
                        class="w-full inline-flex items-center justify-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-xl text-sm font-semibold shadow-sm transition-colors">
                    <i data-lucide="search" class="w-4 h-4"></i>
                    <span>Cek Kendaraan Tersedia</span>
                </button>
            </div>
        </form>

        @if($availabilityError)
            <div class="flex items-center gap-2.5 bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-sm font-medium">
                <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0"></i>
                <span>{{ $availabilityError }}</span>
            </div>
        @endif

        @if($startTime && $endTime && !$availabilityError)
            <div class="border-t border-slate-200 pt-6 space-y-5">
                <!-- Approval Level Banner -->
                <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl text-xs font-medium border {{ $requiresHeadApproval ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-blue-50 border-blue-200 text-blue-800' }}">
                    <i data-lucide="{{ $requiresHeadApproval ? 'git-pull-request' : 'check-circle' }}" class="w-4 h-4 shrink-0"></i>
                    @if($requiresHeadApproval)
                        <span><strong>Persetujuan Berjenjang (2 Tahap):</strong> Durasi &gt; 6 jam atau lintas hari wajib disetujui <strong>Kepala Divisi</strong> terlebih dahulu sebelum Admin Armada.</span>
                    @else
                        <span><strong>Persetujuan Cepat (1 Tahap):</strong> Durasi &le; 6 jam pada hari yang sama langsung diproses oleh <strong>Admin Armada</strong>.</span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                        Armada Tersedia ({{ $availableVehicles->count() }} Unit)
                    </h3>
                    <span class="text-xs text-slate-500">Klik kartu kendaraan untuk memilih unit</span>
                </div>

                @if($availableVehicles->isEmpty())
                    <div class="text-center py-8 bg-slate-50 rounded-xl border border-dashed border-slate-300">
                        <i data-lucide="car-front" class="w-8 h-8 text-slate-400 mx-auto mb-2"></i>
                        <p class="text-sm font-semibold text-slate-700">Tidak ada kendaraan tersedia pada rentang waktu tersebut.</p>
                        <p class="text-xs text-slate-500 mt-1">Silakan pilih jadwal lain di luar jam bentrok.</p>
                    </div>
                @else
                    <!-- Clickable Vehicle Cards -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5" id="vehicleCardGrid">
                        @foreach($availableVehicles as $index => $vehicle)
                        <button type="button"
                                data-vehicle-id="{{ $vehicle->id }}"
                                onclick="selectVehicleCard({{ $vehicle->id }})"
                                class="vehicle-card text-left p-4 rounded-xl border-2 transition-all {{ $index === 0 ? 'border-blue-600 bg-blue-50/40 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-300' }}">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-md bg-slate-900 text-white">
                                    {{ $vehicle->plate_number }}
                                </span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $vehicle->type === 'mobil_dinas' ? 'bg-blue-100 text-blue-700' : 'bg-indigo-100 text-indigo-700' }}">
                                    {{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas (Min SIM A)' : 'Van Logistik (Min SIM B1)' }}
                                </span>
                            </div>
                            <p class="font-bold text-sm text-slate-900">{{ $vehicle->name }}</p>
                            <div class="flex items-center gap-3 mt-2 text-xs text-slate-500">
                                <span class="inline-flex items-center gap-1">
                                    <i data-lucide="users" class="w-3.5 h-3.5"></i> {{ $vehicle->capacity }} org
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <i data-lucide="gauge" class="w-3.5 h-3.5"></i> {{ number_format($vehicle->current_odometer) }} km
                                </span>
                            </div>
                        </button>
                        @endforeach
                    </div>

                    <!-- Step 2: Submission Form -->
                    <form method="POST" action="{{ route('employee.bookings.store') }}"
                          class="bg-slate-50 border border-slate-200 rounded-2xl p-5 sm:p-6 space-y-4">
                        @csrf
                        <input type="hidden" name="start_time" value="{{ $startTime }}">
                        <input type="hidden" name="end_time" value="{{ $endTime }}">

                        <div class="flex items-center gap-2 pb-2 border-b border-slate-200">
                            <i data-lucide="file-plus-2" class="w-4 h-4 text-emerald-600"></i>
                            <h4 class="text-sm font-bold text-slate-900">2. Lengkapi Detail Pengajuan Peminjaman</h4>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="vehicleSelect" class="block text-xs font-semibold text-slate-700 mb-1.5">Kendaraan Terpilih</label>
                                <select id="vehicleSelect" name="vehicle_id" required
                                        onchange="selectVehicleCard(this.value)"
                                        class="w-full border border-slate-300 bg-white rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
                                    @foreach($availableVehicles as $vehicle)
                                        <option value="{{ $vehicle->id }}" @selected(old('vehicle_id') == $vehicle->id)>
                                            {{ $vehicle->plate_number }} — {{ $vehicle->name }} ({{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas' : 'Van Logistik' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="driverPoolSelect" class="block text-xs font-semibold text-slate-700 mb-1.5">Pengemudi Pool (Opsional — Kosongkan untuk Self-Drive)</label>
                                <select id="driverPoolSelect" name="driver_id"
                                        onchange="onDriverPoolChange(this)"
                                        class="w-full border border-slate-300 bg-white rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
                                    <option value="">-- Kemudikan Sendiri (Self-Drive) --</option>
                                    @foreach($availableDrivers as $drv)
                                        <option value="{{ $drv->id }}" data-driver-name="{{ $drv->user?->name }}" @selected(old('driver_id') == $drv->id)>
                                            {{ $drv->user?->name }} — {{ $drv->license_type }} (s.d. {{ $drv->license_expiry->format('d M Y') }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Pengemudi</label>
                                <input id="driverNameInput" type="text" name="driver_name" value="{{ old('driver_name', auth()->user()->name) }}" required
                                       class="w-full border border-slate-300 bg-white rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tujuan Dinas</label>
                                <input type="text" name="destination" value="{{ old('destination') }}" required
                                       placeholder="Contoh: Kawasan Industri Cikarang"
                                       class="w-full border border-slate-300 bg-white rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            </div>

                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Keperluan Dinas</label>
                                <input type="text" name="purpose" value="{{ old('purpose') }}" required
                                       placeholder="Contoh: Kunjungan klien / pengiriman sampel kargo"
                                       class="w-full border border-slate-300 bg-white rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            </div>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit"
                                    class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 rounded-xl text-sm font-semibold shadow-sm transition-colors">
                                <i data-lucide="send" class="w-4 h-4"></i>
                                <span>Kirim Pengajuan Peminjaman</span>
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        @endif
    </div>
</section>

<!-- History Table -->
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center">
                <i data-lucide="history" class="w-5 h-5"></i>
            </div>
            <div>
                <h2 class="text-base font-bold text-slate-900">Riwayat Peminjaman Saya</h2>
                <p class="text-xs text-slate-500">Total {{ $myBookings->count() }} pengajuan tercatat</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-1.5" id="empStatusFilters">
            <button type="button" onclick="filterEmpRows('all', this)" class="emp-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white">Semua</button>
            <button type="button" onclick="filterEmpRows('pending_group', this)" class="emp-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Menunggu</button>
            <button type="button" onclick="filterEmpRows('approved', this)" class="emp-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Approved</button>
            <button type="button" onclick="filterEmpRows('completed', this)" class="emp-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200">Completed</button>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left border-collapse min-w-[760px]">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">Kode</th>
                    <th class="px-6 py-3.5 font-semibold">Kendaraan</th>
                    <th class="px-6 py-3.5 font-semibold">Jadwal Pemakaian</th>
                    <th class="px-6 py-3.5 font-semibold">Tujuan &amp; Pengemudi</th>
                    <th class="px-6 py-3.5 font-semibold">Status Persetujuan</th>
                    <th class="px-6 py-3.5 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($myBookings as $booking)
                @php
                    $badgeMap = [
                        'pending'                => 'bg-amber-50 text-amber-700 border-amber-200',
                        'pending_head_approval'  => 'bg-amber-50 text-amber-800 border-amber-300',
                        'pending_admin_approval' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                        'approved'               => 'bg-blue-50 text-blue-700 border-blue-200',
                        'completed'              => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'rejected'               => 'bg-rose-50 text-rose-700 border-rose-200',
                        'cancelled'              => 'bg-slate-100 text-slate-600 border-slate-200',
                    ];
                    $labelMap = [
                        'pending'                => 'Pending Admin',
                        'pending_head_approval'  => 'Menunggu Kadiv',
                        'pending_admin_approval' => 'Menunggu Admin',
                        'approved'               => 'Approved',
                        'completed'              => 'Completed',
                        'rejected'               => 'Rejected',
                        'cancelled'              => 'Cancelled',
                    ];
                    $isCancellable = in_array($booking->status, \App\Models\Booking::CANCELLABLE_STATUSES, true);
                @endphp
                <tr class="emp-booking-row hover:bg-slate-50/80 transition-colors" data-status="{{ $booking->status }}">
                    <td class="px-6 py-4 font-mono text-xs font-semibold text-slate-800">{{ $booking->booking_code }}</td>
                    <td class="px-6 py-4">
                        <span class="font-mono text-xs font-bold text-slate-900">{{ $booking->vehicle->plate_number }}</span>
                        <span class="block text-xs text-slate-500">{{ $booking->vehicle->name }}</span>
                    </td>
                    <td class="px-6 py-4 text-xs text-slate-700">
                        <span class="font-medium">{{ $booking->start_time->format('d M Y, H:i') }}</span>
                        <span class="block text-slate-400">s.d. {{ $booking->end_time->format('d M Y, H:i') }}</span>
                    </td>
                    <td class="px-6 py-4">
                        <span class="font-medium text-slate-800 text-xs">{{ $booking->destination }}</span>
                        <span class="block text-xs text-slate-500">
                            Pengemudi: {{ $booking->driver_name }}
                            @if($booking->driver)
                                <span class="text-[10px] font-semibold text-cyan-700">({{ $booking->driver->license_type }})</span>
                            @endif
                        </span>
                    </td>
                    <td class="px-6 py-4">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold uppercase border {{ $badgeMap[$booking->status] ?? 'bg-slate-100 text-slate-700' }}">
                            {{ $labelMap[$booking->status] ?? $booking->status }}
                        </span>
                        @if($booking->rejection_reason)
                            <p class="text-[11px] text-rose-600 mt-1 max-w-xs">{{ $booking->rejection_reason }}</p>
                        @endif
                    </td>
                    <td class="px-6 py-4 text-right">
                        @if($isCancellable)
                            <form method="POST" action="{{ route('employee.bookings.cancel', $booking) }}" class="inline">
                                @csrf
                                @method('PATCH')
                                <button type="submit"
                                        class="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:text-white hover:bg-rose-600 border border-rose-200 px-3 py-1.5 rounded-lg transition-colors">
                                    <i data-lucide="x-circle" class="w-3.5 h-3.5"></i>
                                    Batalkan
                                </button>
                            </form>
                        @elseif($booking->returnLog)
                            <span class="text-xs font-medium text-slate-500">{{ number_format($booking->returnLog->distance_km) }} km</span>
                        @else
                            <span class="text-xs text-slate-400">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-10 text-center text-slate-500 text-sm">
                        Belum ada riwayat peminjaman. Gunakan form di atas untuk mengecek armada tersedia.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection

@push('scripts')
<script>
    function setQuickSlot(startDaysAhead, endDaysAhead, startHM, endHM) {
        const dStart = new Date();
        dStart.setDate(dStart.getDate() + startDaysAhead);
        const dEnd = new Date();
        dEnd.setDate(dEnd.getDate() + endDaysAhead);

        const fmt = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        document.getElementById('searchStart').value = `${fmt(dStart)}T${startHM}`;
        document.getElementById('searchEnd').value = `${fmt(dEnd)}T${endHM}`;
    }

    function selectVehicleCard(id) {
        const select = document.getElementById('vehicleSelect');
        if (select) select.value = String(id);
        document.querySelectorAll('.vehicle-card').forEach(card => {
            const active = card.dataset.vehicleId === String(id);
            card.classList.toggle('border-blue-600', active);
            card.classList.toggle('bg-blue-50/40', active);
            card.classList.toggle('ring-2', active);
            card.classList.toggle('ring-blue-100', active);
            card.classList.toggle('border-slate-200', !active);
            card.classList.toggle('bg-white', !active);
        });
    }

    function onDriverPoolChange(selectEl) {
        const selectedOption = selectEl.options[selectEl.selectedIndex];
        const driverName = selectedOption.getAttribute('data-driver-name');
        const nameInput = document.getElementById('driverNameInput');
        if (driverName && nameInput) {
            nameInput.value = driverName;
        }
    }

    function filterEmpRows(status, btn) {
        document.querySelectorAll('.emp-filter-btn').forEach(b => {
            b.className = 'emp-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200';
        });
        btn.className = 'emp-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 text-white';

        const pendingGroup = ['pending', 'pending_head_approval', 'pending_admin_approval'];
        document.querySelectorAll('.emp-booking-row').forEach(row => {
            const rowStatus = row.dataset.status;
            const visible = status === 'all'
                || (status === 'pending_group' && pendingGroup.includes(rowStatus))
                || rowStatus === status;
            row.style.display = visible ? '' : 'none';
        });
    }
</script>
@endpush
