@extends('layouts.app')

@section('title', 'Portal Karyawan — Peminjaman Kendaraan')

@section('content')
@php
    $user = auth()->user();
    $pendingCount   = $bookingStats['pending'] ?? 0;
    $approvedCount  = $bookingStats['approved'] ?? 0;
    $completedCount = $bookingStats['completed'] ?? 0;
    $totalCount     = $bookingStats['total'] ?? $myBookings->count();
    $hasSearch      = $startTime && $endTime && !$availabilityError;
@endphp

<!-- Page Header -->
<div class="page-head">
    <div>
        <div class="page-head__eyebrow">
            <i data-lucide="building-2" class="ic ic-xs"></i>
            <span>{{ $user->division->name ?? 'Divisi Operasional' }}</span>
            @if($user->branch)
                <span>&bull;</span>
                <span>{{ $user->branch->name }} ({{ $user->branch->code }})</span>
            @endif
        </div>
        <h1 class="page-title">Halo, {{ $user->name }}</h1>
        <p class="page-sub">Cek ketersediaan armada &amp; pengemudi cabang secara real-time, lalu ajukan peminjaman dinas.</p>
    </div>
    <div class="stat-inline">
        <div class="stat-chip">
            <span>Menunggu</span>
            <strong class="text-amber">{{ $pendingCount }}</strong>
        </div>
        <div class="stat-chip">
            <span>Disetujui</span>
            <strong class="text-blue">{{ $approvedCount }}</strong>
        </div>
        <div class="stat-chip">
            <span>Selesai</span>
            <strong class="text-green">{{ $completedCount }}</strong>
        </div>
    </div>
</div>

<!-- Booking Wizard: Step 1 Availability & Step 2 Form -->
<section class="card">
    <div class="card__head">
        <div>
            <div class="steps">
                <span class="step {{ !$hasSearch ? 'is-active' : 'is-done' }}">
                    <span class="step__num">1</span>
                    <span>Cek Jadwal &amp; Armada</span>
                </span>
                <span class="step-sep"></span>
                <span class="step {{ $hasSearch ? 'is-active' : '' }}">
                    <span class="step__num">2</span>
                    <span>Pilih Unit &amp; Ajukan</span>
                </span>
            </div>
            <p class="card__sub mt-4">
                Jam operasional 07:00 – 20:00 WIB &bull; &le; 6 jam (1 tahap Admin) &bull; &gt; 6 jam / lintas hari (Kadiv &rarr; Admin)
            </p>
        </div>

        <div class="row wrap">
            <button type="button" data-quick-slot="1,1,09:00,12:00" class="btn btn-secondary btn-xs">
                Besok 3 Jam (09:00–12:00)
            </button>
            <button type="button" data-quick-slot="1,1,08:00,17:00" class="btn btn-secondary btn-xs">
                Besok 9 Jam / Kadiv (08:00–17:00)
            </button>
        </div>
    </div>

    <div class="card__body stack">
        <form method="GET" action="{{ route('employee.bookings.index') }}" class="form-grid form-grid--3" style="align-items:end">
            <div class="field">
                <label for="searchStart" class="label">Tanggal &amp; Jam Mulai</label>
                <input id="searchStart" type="datetime-local" name="start_time" value="{{ $startTime }}" required class="input">
            </div>
            <div class="field">
                <label for="searchEnd" class="label">Tanggal &amp; Jam Selesai</label>
                <input id="searchEnd" type="datetime-local" name="end_time" value="{{ $endTime }}" required class="input">
            </div>
            <div class="field">
                <button type="submit" class="btn btn-primary btn-block">
                    <i data-lucide="search" class="ic ic-sm"></i>
                    <span>Cek Kendaraan Tersedia</span>
                </button>
            </div>
        </form>

        @if($availabilityError)
            <div class="alert alert-error" role="alert">
                <i data-lucide="alert-triangle" class="ic ic-sm"></i>
                <div class="alert__body">{{ $availabilityError }}</div>
            </div>
        @endif

        @if($hasSearch)
            <hr class="divider">

            <div class="alert {{ $requiresHeadApproval ? 'alert-warning' : 'alert-info' }}">
                <i data-lucide="{{ $requiresHeadApproval ? 'git-pull-request' : 'check-circle' }}" class="ic ic-sm"></i>
                <div class="alert__body">
                    @if($requiresHeadApproval)
                        <strong>Persetujuan Berjenjang (2 Tahap):</strong> Durasi &gt; 6 jam atau lintas hari wajib disetujui <strong>Kepala Divisi</strong> terlebih dahulu sebelum Admin Armada.
                    @else
                        <strong>Persetujuan Cepat (1 Tahap):</strong> Durasi &le; 6 jam pada hari yang sama langsung diproses oleh <strong>Admin Armada</strong>.
                    @endif
                </div>
            </div>

            <div class="row between wrap">
                <div class="row">
                    <span style="width:8px;height:8px;border-radius:999px;background:var(--green-solid);display:inline-block"></span>
                    <h3 class="sm bold">Armada Tersedia ({{ $availableVehicles->count() }} Unit)</h3>
                </div>
                <span class="xs muted">Klik kartu kendaraan untuk memilih unit</span>
            </div>

            @if($availableVehicles->isEmpty())
                <div class="empty card card--muted">
                    <div class="empty__icon"><i data-lucide="car-front" class="ic"></i></div>
                    <p class="empty__title">Tidak ada kendaraan tersedia pada rentang waktu tersebut.</p>
                    <p class="empty__text">Silakan pilih jadwal lain di luar jam bentrok.</p>
                </div>
            @else
                @php
                    $oldVehicleId = old('vehicle_id') ? (int) old('vehicle_id') : null;
                    $selectedVehicleId = ($oldVehicleId && $availableVehicles->contains('id', $oldVehicleId))
                        ? $oldVehicleId
                        : $availableVehicles->first()?->id;
                    $oldDriverId = old('driver_id') ? (int) old('driver_id') : null;
                    $selectedDriverId = ($oldDriverId && $availableDrivers->contains('id', $oldDriverId))
                        ? $oldDriverId
                        : null;
                @endphp
                <div class="grid-cards" id="vehicleCardGrid">
                    @foreach($availableVehicles as $vehicle)
                    @php $isSelected = $selectedVehicleId === $vehicle->id; @endphp
                    <button type="button"
                            data-vehicle-id="{{ $vehicle->id }}"
                            data-vehicle-type="{{ $vehicle->type }}"
                            class="select-card vehicle-card {{ $isSelected ? 'is-selected' : '' }}">
                        <div class="row between">
                            <span class="plate">{{ $vehicle->plate_number }}</span>
                            <span class="select-card__check" aria-hidden="true"></span>
                        </div>
                        <div>
                            <p class="strong sm">{{ $vehicle->name }}</p>
                            <span class="badge badge-plain mt-4 {{ $vehicle->type === 'mobil_dinas' ? 'badge-blue' : 'badge-indigo' }}">
                                {{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas · Min SIM A' : 'Van Logistik · Min SIM B1' }}
                            </span>
                        </div>
                        <div class="meta">
                            <span><i data-lucide="users" class="ic ic-xs"></i> {{ $vehicle->capacity }} org</span>
                            <span><i data-lucide="gauge" class="ic ic-xs"></i> {{ number_format($vehicle->current_odometer) }} km</span>
                        </div>
                    </button>
                    @endforeach
                </div>

                <!-- Step 2 Submission Form -->
                <form method="POST" action="{{ route('employee.bookings.store') }}" class="card card--muted">
                    @csrf
                    <input type="hidden" name="start_time" value="{{ $startTime }}">
                    <input type="hidden" name="end_time" value="{{ $endTime }}">

                    <div class="card__body stack">
                        <div class="row">
                            <i data-lucide="file-plus-2" class="ic ic-sm text-green"></i>
                            <h4 class="sm bold">Lengkapi Detail Pengajuan Peminjaman</h4>
                        </div>

                        <div class="form-grid form-grid--2">
                            <div class="field">
                                <label for="vehicleSelect" class="label">Kendaraan Terpilih</label>
                                <select id="vehicleSelect" name="vehicle_id" required class="select">
                                    @foreach($availableVehicles as $vehicle)
                                        <option value="{{ $vehicle->id }}"
                                                data-vehicle-type="{{ $vehicle->type }}"
                                                @selected($selectedVehicleId === $vehicle->id)>
                                            {{ $vehicle->plate_number }} — {{ $vehicle->name }} ({{ $vehicle->type === 'mobil_dinas' ? 'Mobil Dinas' : 'Van Logistik' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="field">
                                <label for="driverPoolSelect" class="label">Pengemudi Pool (Opsional)</label>
                                <select id="driverPoolSelect" name="driver_id" class="select">
                                    <option value="">-- Kemudikan Sendiri (Self-Drive) --</option>
                                    @foreach($availableDrivers as $drv)
                                        <option value="{{ $drv->id }}"
                                                data-driver-name="{{ $drv->user?->name }}"
                                                data-license-type="{{ $drv->license_type }}"
                                                @selected($selectedDriverId === $drv->id)>
                                            {{ $drv->user?->name }} — {{ $drv->license_type }} (s.d. {{ $drv->license_expiry->format('d M Y') }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="field">
                                <label for="driverNameInput" class="label">Nama Pengemudi</label>
                                <input id="driverNameInput" type="text" name="driver_name"
                                       value="{{ old('driver_name', $user->name) }}"
                                       data-self-name="{{ $user->name }}"
                                       required maxlength="120" class="input">
                            </div>

                            <div class="field">
                                <label for="destinationInput" class="label">Tujuan Dinas</label>
                                <input id="destinationInput" type="text" name="destination" value="{{ old('destination') }}" required maxlength="255"
                                       placeholder="Contoh: Kawasan Industri Cikarang" class="input">
                            </div>

                            <div class="field span-2">
                                <label for="purposeInput" class="label">Keperluan Dinas</label>
                                <input id="purposeInput" type="text" name="purpose" value="{{ old('purpose') }}" required maxlength="255"
                                       placeholder="Contoh: Kunjungan klien / pengiriman sampel kargo" class="input">
                            </div>
                        </div>

                        <div class="row end">
                            <button type="submit" class="btn btn-success">
                                <i data-lucide="send" class="ic ic-sm"></i>
                                <span>Kirim Pengajuan Peminjaman</span>
                            </button>
                        </div>
                    </div>
                </form>
            @endif
        @endif
    </div>
</section>

<!-- Personal Booking History -->
<section class="card">
    <div class="card__head">
        <div>
            <h2 class="card__title">
                <i data-lucide="history" class="ic ic-sm muted"></i>
                Riwayat Peminjaman Saya
            </h2>
            <p class="card__sub">Total {{ $totalCount }} pengajuan tercatat</p>
        </div>

        <div class="row wrap">
            <div class="search">
                <i data-lucide="search" class="ic ic-xs"></i>
                <input type="search" class="input" placeholder="Cari kode, plat, tujuan..." data-search-table="empBookingsTable" aria-label="Cari riwayat">
            </div>
            <div class="seg" data-filter-table="empBookingsTable">
                <button type="button" data-filter="all" class="is-active">Semua</button>
                <button type="button" data-filter="pending,pending_head_approval,pending_admin_approval">Menunggu</button>
                <button type="button" data-filter="approved">Approved</button>
                <button type="button" data-filter="completed">Completed</button>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table table--stack" id="empBookingsTable">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Kendaraan</th>
                    <th>Jadwal Pemakaian</th>
                    <th>Tujuan &amp; Pengemudi</th>
                    <th>Status</th>
                    <th class="actions">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($myBookings as $booking)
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
                        'pending'                => 'Pending Admin',
                        'pending_head_approval'  => 'Menunggu Kadiv',
                        'pending_admin_approval' => 'Menunggu Admin',
                        'approved'               => 'Approved',
                        'completed'              => 'Completed',
                        'rejected'               => 'Rejected',
                        'cancelled'              => 'Cancelled',
                        default                  => $booking->status,
                    };
                    $isCancellable = in_array($booking->status, \App\Models\Booking::CANCELLABLE_STATUSES, true);
                @endphp
                <tr data-status="{{ $booking->status }}">
                    <td data-label="Kode">
                        <span class="mono strong">{{ $booking->booking_code }}</span>
                    </td>
                    <td data-label="Kendaraan">
                        <span class="plate">{{ $booking->vehicle?->plate_number ?? '-' }}</span>
                        <span class="cell-sub">{{ $booking->vehicle?->name ?? '-' }}</span>
                    </td>
                    <td data-label="Jadwal">
                        <span class="cell-main xs">{{ $booking->start_time->format('d M Y, H:i') }}</span>
                        <span class="cell-sub">s.d. {{ $booking->end_time->format('d M Y, H:i') }}</span>
                    </td>
                    <td data-label="Tujuan">
                        <span class="cell-main xs">{{ $booking->destination }}</span>
                        <span class="cell-sub">
                            {{ $booking->driver_name }}
                            @if($booking->driver)
                                <span class="text-cyan">({{ $booking->driver->license_type }})</span>
                            @endif
                        </span>
                    </td>
                    <td data-label="Status">
                        <div>
                            <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                            @if($booking->rejection_reason)
                                <span class="cell-sub text-red max-w-xs">{{ $booking->rejection_reason }}</span>
                            @endif
                        </div>
                    </td>
                    <td class="actions" data-label="Aksi">
                        @if($isCancellable)
                            <form method="POST" action="{{ route('employee.bookings.cancel', $booking) }}" class="inline-actions">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-danger-soft btn-xs">
                                    <i data-lucide="x-circle" class="ic ic-xs"></i>
                                    Batalkan
                                </button>
                            </form>
                        @elseif($booking->returnLog)
                            <span class="badge badge-plain badge-green">+{{ number_format($booking->returnLog->distance_km) }} km</span>
                        @else
                            <span class="xs subtle">&mdash;</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr class="empty-row">
                    <td colspan="6">Belum ada riwayat peminjaman. Gunakan form di atas untuk mengecek armada tersedia.</td>
                </tr>
                @endforelse
                <tr class="empty-row" data-filter-empty hidden>
                    <td colspan="6">Tidak ada transaksi yang cocok dengan filter pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $myBookings])
</section>
@endsection

@push('scripts')
<script>
    (function () {
        var licenseRanks = { SIM_A: 1, SIM_B1: 2, SIM_B2: 3 };

        function syncDriverCompatibility() {
            var vehicleSelect = document.getElementById('vehicleSelect');
            var driverSelect = document.getElementById('driverPoolSelect');
            if (!vehicleSelect || !driverSelect) return;

            var vOpt = vehicleSelect.options[vehicleSelect.selectedIndex];
            var minRank = vOpt && vOpt.dataset.vehicleType === 'van_logistik' ? 2 : 1;
            var changed = false;

            Array.prototype.forEach.call(driverSelect.options, function (opt) {
                if (!opt.value) return;
                var rank = licenseRanks[opt.dataset.licenseType || ''] || 0;
                var incompatible = rank < minRank;
                opt.disabled = incompatible;
                if (incompatible && opt.selected) {
                    driverSelect.value = '';
                    changed = true;
                }
            });

            if (changed) onDriverPoolChange(driverSelect);
        }

        function setQuickSlot(startDaysAhead, endDaysAhead, startHM, endHM) {
            var dStart = new Date();
            dStart.setDate(dStart.getDate() + startDaysAhead);
            var dEnd = new Date();
            dEnd.setDate(dEnd.getDate() + endDaysAhead);
            var fmt = function (d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            };
            document.getElementById('searchStart').value = fmt(dStart) + 'T' + startHM;
            document.getElementById('searchEnd').value = fmt(dEnd) + 'T' + endHM;
        }

        function selectVehicleCard(id) {
            var select = document.getElementById('vehicleSelect');
            if (select) select.value = String(id);
            document.querySelectorAll('.vehicle-card').forEach(function (card) {
                card.classList.toggle('is-selected', card.dataset.vehicleId === String(id));
            });
            syncDriverCompatibility();
        }

        function onDriverPoolChange(selectEl) {
            var opt = selectEl.options[selectEl.selectedIndex];
            var nameInput = document.getElementById('driverNameInput');
            if (!nameInput) return;
            var driverName = opt && opt.value ? (opt.getAttribute('data-driver-name') || '') : '';
            nameInput.value = driverName !== '' ? driverName : (nameInput.dataset.selfName || '');
        }

        document.addEventListener('click', function (e) {
            if (!e.target || e.target.nodeType !== 1 || !e.target.closest) return;
            var slotBtn = e.target.closest('[data-quick-slot]');
            if (slotBtn) {
                var parts = (slotBtn.dataset.quickSlot || '').split(',');
                if (parts.length === 4) {
                    setQuickSlot(parseInt(parts[0], 10), parseInt(parts[1], 10), parts[2], parts[3]);
                }
                return;
            }
            var card = e.target.closest('.vehicle-card[data-vehicle-id]');
            if (card) {
                selectVehicleCard(card.dataset.vehicleId);
            }
        });

        document.getElementById('vehicleSelect')?.addEventListener('change', function () {
            selectVehicleCard(this.value);
        });

        document.getElementById('driverPoolSelect')?.addEventListener('change', function () {
            onDriverPoolChange(this);
        });

        syncDriverCompatibility();
    })();
</script>
@endpush
