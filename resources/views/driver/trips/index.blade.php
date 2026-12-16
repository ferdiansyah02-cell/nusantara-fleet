@extends('layouts.app')

@section('title', 'Portal Pengemudi — Jadwal & Check-In/Out')

@section('content')
@php
    $activeTrips    = $tripStats['active'] ?? 0;
    $completedTrips = $tripStats['completed'] ?? 0;
    $activeTripItems = $trips instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? $trips->getCollection()->where('status', 'approved')
        : $trips->where('status', 'approved');
@endphp

<!-- Driver Profile & License Header -->
<div class="page-head">
    <div>
        <div class="page-head__eyebrow">
            <i data-lucide="compass" class="ic ic-xs text-cyan"></i>
            <span>Portal Pengemudi Pool</span>
            @if($driver?->branch)
                <span>&bull;</span>
                <span>{{ $driver->branch->name }} ({{ $driver->branch->code }})</span>
            @endif
        </div>
        <h1 class="page-title">{{ auth()->user()->name }}</h1>
        @if($driver)
            <div class="row wrap mt-8" style="gap:8px">
                <span class="plate">{{ $driver->license_type }} &bull; {{ $driver->license_number }}</span>
                <span class="xs muted">Berlaku s.d. <strong class="strong">{{ $driver->license_expiry?->format('d M Y') ?? '—' }}</strong></span>
                <span class="badge {{ $driver->status === 'on_duty' ? 'badge-amber' : ($driver->status === 'available' ? 'badge-green' : 'badge-gray') }}">
                    {{ $driver->status === 'on_duty' ? 'Sedang Bertugas' : ($driver->status === 'available' ? 'Siap Tugas' : 'Tidak Aktif') }}
                </span>
            </div>
        @endif
    </div>

    <div class="stat-inline">
        <div class="stat-chip">
            <span>Jadwal Aktif</span>
            <strong class="text-cyan">{{ $activeTrips }}</strong>
        </div>
        <div class="stat-chip">
            <span>Selesai</span>
            <strong class="text-green">{{ $completedTrips }}</strong>
        </div>
    </div>
</div>

<!-- Active Trip Action Cards (Mobile-Friendly 1-Tap Check-Out / Check-In) -->
@if($activeTripItems->isNotEmpty())
<section class="stack-sm">
    <div class="row between">
        <h2 class="sm bold">Penugasan Aktif Saat Ini ({{ $activeTripItems->count() }})</h2>
        <span class="xs muted">Catat KM awal saat berangkat &amp; KM akhir saat tiba</span>
    </div>
    <div class="grid-cards">
        @foreach($activeTripItems as $trip)
        @php $isOnTrip = (bool) $trip->checkoutLog; @endphp
        <article class="trip-card {{ $isOnTrip ? 'is-ontrip' : '' }}">
            <div class="row between">
                <span class="plate">{{ $trip->vehicle?->plate_number ?? '-' }}</span>
                @if($isOnTrip)
                    <span class="badge badge-cyan">ON TRIP &bull; KM {{ number_format($trip->checkoutLog->odometer_start) }}</span>
                @else
                    <span class="badge badge-blue">Siap Berangkat</span>
                @endif
            </div>

            <div>
                <p class="strong sm">{{ $trip->destination }}</p>
                <p class="xs muted mt-4">{{ $trip->purpose }}</p>
            </div>

            <div class="meta">
                <span><i data-lucide="car" class="ic ic-xs"></i> {{ $trip->vehicle?->name ?? '-' }}</span>
                <span><i data-lucide="user" class="ic ic-xs"></i> {{ $trip->user?->name ?? '-' }}</span>
                <span>
                    <i data-lucide="clock" class="ic ic-xs"></i>
                    {{ $trip->start_time->format('d M, H:i') }} – {{ $trip->start_time->isSameDay($trip->end_time) ? $trip->end_time->format('H:i') : $trip->end_time->format('d M, H:i') }}
                </span>
            </div>

            <div>
                @if(!$isOnTrip)
                    <button type="button"
                            data-driver-modal="checkout"
                            data-action="{{ route('driver.trips.checkout', $trip) }}"
                            data-code="{{ $trip->booking_code }}"
                            data-plate="{{ $trip->vehicle?->plate_number ?? '-' }}"
                            data-odometer="{{ (int) ($trip->vehicle?->current_odometer ?? 0) }}"
                            class="btn btn-cyan btn-block">
                        <i data-lucide="play" class="ic ic-sm"></i>
                        Check-Out (Catat KM Awal)
                    </button>
                @else
                    <button type="button"
                            data-driver-modal="checkin"
                            data-action="{{ route('driver.trips.checkin', $trip) }}"
                            data-code="{{ $trip->booking_code }}"
                            data-plate="{{ $trip->vehicle?->plate_number ?? '-' }}"
                            data-odometer="{{ (int) $trip->checkoutLog->odometer_start }}"
                            class="btn btn-success btn-block">
                        <i data-lucide="flag" class="ic ic-sm"></i>
                        Check-In (Selesai &amp; Biaya)
                    </button>
                @endif
            </div>
        </article>
        @endforeach
    </div>
</section>
@endif

<!-- All Assigned Trips Table -->
<section class="card">
    <div class="card__head">
        <div>
            <h2 class="card__title">
                <i data-lucide="calendar-days" class="ic ic-sm muted"></i>
                Daftar Penugasan Perjalanan
            </h2>
            <p class="card__sub">Lakukan Check-Out saat keberangkatan dan Check-In saat kembali ke pool.</p>
        </div>
        <div class="row wrap">
            <div class="search">
                <i data-lucide="search" class="ic ic-xs"></i>
                <input type="search" class="input" placeholder="Cari kode, plat, tujuan..." data-search-table="driverTripsTable" aria-label="Cari perjalanan">
            </div>
            <div class="seg" data-filter-table="driverTripsTable">
                <button type="button" data-filter="all" class="is-active">Semua</button>
                <button type="button" data-filter="approved">Aktif</button>
                <button type="button" data-filter="completed">Selesai</button>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table table--stack" id="driverTripsTable">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Unit Kendaraan</th>
                    <th>Pemohon &amp; Divisi</th>
                    <th>Jadwal &amp; Tujuan</th>
                    <th>Status</th>
                    <th class="actions">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trips as $trip)
                @php
                    $tripStatusLabel = match($trip->status) {
                        'pending'                => 'Pending Admin',
                        'pending_head_approval'  => 'Menunggu Kadiv',
                        'pending_admin_approval' => 'Menunggu Admin',
                        'rejected'               => 'Ditolak',
                        'cancelled'              => 'Dibatalkan',
                        default                  => $trip->status,
                    };
                    $tripBadgeClass = match($trip->status) {
                        'pending_head_approval'  => 'badge-orange',
                        'pending_admin_approval' => 'badge-indigo',
                        'rejected'               => 'badge-red',
                        'cancelled'              => 'badge-gray',
                        default                  => 'badge-amber',
                    };
                @endphp
                <tr data-status="{{ $trip->status }}">
                    <td data-label="Kode" class="mono strong">{{ $trip->booking_code }}</td>
                    <td data-label="Kendaraan">
                        <span class="plate">{{ $trip->vehicle?->plate_number ?? '-' }}</span>
                        <span class="cell-sub">{{ $trip->vehicle?->name ?? '-' }} &bull; {{ number_format($trip->vehicle?->current_odometer ?? 0) }} km</span>
                    </td>
                    <td data-label="Pemohon">
                        <span class="cell-main xs">{{ $trip->user?->name ?? '-' }}</span>
                        <span class="cell-sub">{{ $trip->division?->name ?? '-' }}</span>
                    </td>
                    <td data-label="Jadwal & Tujuan">
                        <span class="cell-main xs">{{ $trip->destination }}</span>
                        <span class="cell-sub">{{ $trip->start_time->format('d M Y, H:i') }} – {{ $trip->end_time->format('d M Y, H:i') }}</span>
                        <span class="cell-sub subtle max-w-xs truncate">{{ $trip->purpose }}</span>
                    </td>
                    <td data-label="Status">
                        @if($trip->status === 'approved' && $trip->checkoutLog)
                            <span class="badge badge-cyan">ON TRIP (KM {{ number_format($trip->checkoutLog->odometer_start) }})</span>
                        @elseif($trip->status === 'approved')
                            <span class="badge badge-blue">Siap Berangkat</span>
                        @elseif($trip->status === 'completed')
                            <span class="badge badge-green">Selesai</span>
                        @else
                            <span class="badge {{ $tripBadgeClass }}">{{ $tripStatusLabel }}</span>
                        @endif
                    </td>
                    <td class="actions" data-label="Aksi">
                        @if($trip->status === 'approved' && !$trip->checkoutLog)
                            <button type="button"
                                    data-driver-modal="checkout"
                                    data-action="{{ route('driver.trips.checkout', $trip) }}"
                                    data-code="{{ $trip->booking_code }}"
                                    data-plate="{{ $trip->vehicle?->plate_number ?? '-' }}"
                                    data-odometer="{{ (int) ($trip->vehicle?->current_odometer ?? 0) }}"
                                    class="btn btn-cyan btn-sm">
                                <i data-lucide="play" class="ic ic-xs"></i> Check-Out
                            </button>
                        @elseif($trip->status === 'approved' && $trip->checkoutLog)
                            <button type="button"
                                    data-driver-modal="checkin"
                                    data-action="{{ route('driver.trips.checkin', $trip) }}"
                                    data-code="{{ $trip->booking_code }}"
                                    data-plate="{{ $trip->vehicle?->plate_number ?? '-' }}"
                                    data-odometer="{{ (int) $trip->checkoutLog->odometer_start }}"
                                    class="btn btn-success btn-sm">
                                <i data-lucide="flag" class="ic ic-xs"></i> Check-In
                            </button>
                        @elseif($trip->returnLog)
                            <span class="badge badge-plain badge-green">+{{ number_format($trip->returnLog->distance_km) }} km</span>
                        @elseif(in_array($trip->status, ['pending', 'pending_head_approval', 'pending_admin_approval'], true))
                            <span class="xs muted">Menunggu Approval</span>
                        @elseif($trip->status === 'rejected')
                            <span class="xs text-red">Ditolak</span>
                        @elseif($trip->status === 'cancelled')
                            <span class="xs subtle">Dibatalkan</span>
                        @else
                            <span class="xs subtle">&mdash;</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr class="empty-row">
                    <td colspan="6">Belum ada jadwal penugasan perjalanan untuk Anda.</td>
                </tr>
                @endforelse
                <tr class="empty-row" data-filter-empty hidden>
                    <td colspan="6">Tidak ada perjalanan yang cocok dengan filter.</td>
                </tr>
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $trips])
</section>

<!-- Check-Out Modal -->
<div id="checkOutModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="checkOutTitle">
    <div class="modal__panel">
        <div class="modal__head">
            <div>
                <h3 id="checkOutTitle" class="modal__title">Check-Out Keberangkatan</h3>
                <p id="checkOutInfo" class="modal__sub"></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-modal-close aria-label="Tutup">
                <i data-lucide="x" class="ic"></i>
            </button>
        </div>
        <form id="checkOutForm" method="POST" action="">
            @csrf
            <div class="modal__body">
                <div class="field">
                    <label for="checkOutOdoInput" class="label">Odometer Awal (KM)</label>
                    <input id="checkOutOdoInput" type="number" name="start_odometer" min="0" max="4294967295" required class="input">
                </div>
                <div class="field">
                    <label for="checkOutNotes" class="label">Catatan Awal (Opsional)</label>
                    <input id="checkOutNotes" type="text" name="notes" placeholder="Kondisi unit siap jalan..." class="input">
                </div>
            </div>
            <div class="modal__foot">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-cyan">Mulai Perjalanan</button>
            </div>
        </form>
    </div>
</div>

<!-- Check-In Modal -->
<div id="checkInModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="checkInTitle">
    <div class="modal__panel modal__panel--lg">
        <div class="modal__head">
            <div>
                <h3 id="checkInTitle" class="modal__title">Check-In Pengembalian Kendaraan</h3>
                <p id="checkInInfo" class="modal__sub"></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-modal-close aria-label="Tutup">
                <i data-lucide="x" class="ic"></i>
            </button>
        </div>
        <form id="checkInForm" method="POST" action="">
            @csrf
            <div class="modal__body">
                <div class="field">
                    <label for="checkInOdoInput" class="label">Odometer Akhir (KM)</label>
                    <input id="checkInOdoInput" type="number" name="end_odometer" min="0" max="4294967295" required class="input">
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
                    <label class="label">Catatan Kondisi</label>
                    <input type="text" name="notes" placeholder="Catatan perjalanan / kondisi akhir..." class="input">
                </div>
            </div>
            <div class="modal__foot">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-success">Simpan Check-In</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest ? e.target.closest('[data-driver-modal]') : null;
        if (!btn) return;

        var mode = btn.dataset.driverModal;
        var actionUrl = btn.dataset.action || '';
        var code = btn.dataset.code || '';
        var plate = btn.dataset.plate || '-';
        var odo = Number(btn.dataset.odometer || 0);

        if (mode === 'checkout') {
            var outForm = document.getElementById('checkOutForm');
            outForm.reset();
            outForm.action = actionUrl;
            document.getElementById('checkOutInfo').textContent = code + ' · ' + plate + ' (Odometer tercatat: ' + odo.toLocaleString('id-ID') + ' km)';
            var outInput = document.getElementById('checkOutOdoInput');
            outInput.min = String(odo);
            outInput.value = String(odo);
            window.NF.openModal('checkOutModal');
        } else if (mode === 'checkin') {
            var inForm = document.getElementById('checkInForm');
            inForm.reset();
            inForm.action = actionUrl;
            document.getElementById('checkInInfo').textContent = code + ' · ' + plate + ' (KM Awal: ' + odo.toLocaleString('id-ID') + ' km)';
            var inInput = document.getElementById('checkInOdoInput');
            inInput.min = String(odo);
            inInput.value = String(odo + 30);
            window.NF.openModal('checkInModal');
        }
    });
</script>
@endpush
