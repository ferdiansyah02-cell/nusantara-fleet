@extends('layouts.app')

@section('title', 'Portal Kepala Divisi — Persetujuan Berjenjang')

@section('content')
@php
    $user = auth()->user();
    $pendingCount = $pendingQueue->count();
    $approvedHistoryCount = $decisionHistory->where('decision', 'approved')->count();
    $rejectedHistoryCount = $decisionHistory->where('decision', 'rejected')->count();
@endphp

<!-- Page Header -->
<div class="page-head">
    <div>
        <div class="page-head__eyebrow">
            <i data-lucide="shield-check" class="ic ic-xs text-amber"></i>
            <span>Persetujuan Tahap 1</span>
            <span>&bull;</span>
            <span>{{ $user->division->name ?? 'Divisi' }}</span>
            @if($user->branch)
                <span>&bull;</span>
                <span>{{ $user->branch->name }}</span>
            @endif
        </div>
        <h1 class="page-title">Antrean Persetujuan Kepala Divisi</h1>
        <p class="page-sub">
            Verifikasi peminjaman berdurasi &gt; 6 jam atau perjalanan dinas lintas hari sebelum diteruskan ke Admin Armada.
        </p>
    </div>
</div>

<!-- KPI Summary Strip -->
<section class="kpi-grid kpi-grid--3">
    <div class="kpi">
        <div>
            <p class="kpi__label">Menunggu Persetujuan</p>
            <p class="kpi__value {{ $pendingCount > 0 ? 'text-amber' : '' }}">{{ $pendingCount }}</p>
            <p class="kpi__meta">Perlu keputusan tahap 1</p>
        </div>
        <span class="kpi__icon tone-amber"><i data-lucide="clock" class="ic"></i></span>
    </div>
    <div class="kpi">
        <div>
            <p class="kpi__label">Disetujui (Riwayat)</p>
            <p class="kpi__value text-green">{{ $approvedHistoryCount }}</p>
            <p class="kpi__meta">Diteruskan ke Admin Armada</p>
        </div>
        <span class="kpi__icon tone-green"><i data-lucide="check-circle-2" class="ic"></i></span>
    </div>
    <div class="kpi">
        <div>
            <p class="kpi__label">Ditolak (Riwayat)</p>
            <p class="kpi__value text-red">{{ $rejectedHistoryCount }}</p>
            <p class="kpi__meta">30 keputusan terbaru</p>
        </div>
        <span class="kpi__icon tone-red"><i data-lucide="x-circle" class="ic"></i></span>
    </div>
</section>

<!-- Pending Stage 1 Queue -->
<section class="card">
    <div class="card__head">
        <div>
            <h2 class="card__title">
                <i data-lucide="clipboard-list" class="ic ic-sm text-amber"></i>
                Antrean Menunggu Keputusan
                <span class="count-pill {{ $pendingCount > 0 ? 'count-pill--amber' : '' }}">{{ $pendingCount }}</span>
            </h2>
            <p class="card__sub">Pengajuan yang disetujui otomatis masuk antrean final Admin Armada.</p>
        </div>
        @if($pendingCount > 0)
        <div class="search">
            <i data-lucide="search" class="ic ic-xs"></i>
            <input type="search" class="input" placeholder="Cari pemohon, plat, tujuan..." data-search-table="kadivQueueTable" aria-label="Cari antrean">
        </div>
        @endif
    </div>

    <div class="table-wrap">
        <table class="table table--stack" id="kadivQueueTable">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Pemohon</th>
                    <th>Kendaraan &amp; Pengemudi</th>
                    <th>Jadwal &amp; Durasi</th>
                    <th>Tujuan &amp; Keperluan</th>
                    <th class="actions">Keputusan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pendingQueue as $booking)
                @php
                    $durationHours = round($booking->start_time->diffInMinutes($booking->end_time) / 60, 1);
                    $isCrossDay = !$booking->start_time->isSameDay($booking->end_time);
                @endphp
                <tr data-row="1">
                    <td data-label="Kode">
                        <span class="mono strong">{{ $booking->booking_code }}</span>
                    </td>
                    <td data-label="Pemohon">
                        <span class="cell-main xs">{{ $booking->user?->name ?? '-' }}</span>
                        <span class="cell-sub">{{ $booking->user?->employee_code ?? '-' }}</span>
                    </td>
                    <td data-label="Kendaraan">
                        <span class="plate">{{ $booking->vehicle?->plate_number ?? '-' }}</span>
                        <span class="cell-sub">{{ $booking->vehicle?->name ?? '-' }}</span>
                        <span class="cell-sub text-blue">Pengemudi: {{ $booking->driver_name }}</span>
                    </td>
                    <td data-label="Jadwal">
                        <span class="cell-main xs">{{ $booking->start_time->format('d M Y, H:i') }}</span>
                        <span class="cell-sub">s.d. {{ $booking->end_time->format('d M Y, H:i') }}</span>
                        <span class="badge badge-plain badge-amber mt-4">
                            {{ $durationHours }} jam{{ $isCrossDay ? ' · Lintas Hari' : '' }}
                        </span>
                    </td>
                    <td data-label="Tujuan">
                        <span class="cell-main xs">{{ $booking->destination }}</span>
                        <span class="cell-sub max-w-xs">{{ $booking->purpose }}</span>
                    </td>
                    <td class="actions" data-label="Keputusan">
                        <div class="inline-actions">
                            <form method="POST" action="{{ route('division-head.approvals.approve', $booking) }}" class="inline-actions">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="notes" placeholder="Catatan opsional..."
                                       class="input input-sm hide-mobile" style="width:150px">
                                <button type="submit" class="btn btn-success btn-sm">
                                    <i data-lucide="check" class="ic ic-xs"></i>
                                    Setujui
                                </button>
                            </form>
                            <button type="button"
                                    data-head-reject-btn
                                    data-action="{{ route('division-head.approvals.reject', $booking) }}"
                                    data-code="{{ $booking->booking_code }}"
                                    data-destination="{{ $booking->destination }}"
                                    class="btn btn-danger-soft btn-sm">
                                <i data-lucide="x" class="ic ic-xs"></i>
                                Tolak
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr class="empty-row">
                    <td colspan="6">Tidak ada pengajuan yang menunggu persetujuan Kepala Divisi saat ini.</td>
                </tr>
                @endforelse
                <tr class="empty-row" data-filter-empty hidden>
                    <td colspan="6">Tidak ada pengajuan yang cocok dengan pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<!-- Decision Audit History -->
<section class="card">
    <div class="card__head">
        <div>
            <h2 class="card__title">
                <i data-lucide="history" class="ic ic-sm muted"></i>
                Riwayat Keputusan Persetujuan Divisi
            </h2>
            <p class="card__sub">Jejak audit 30 keputusan terbaru pada divisi Anda</p>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table table--stack">
            <thead>
                <tr>
                    <th>Waktu Keputusan</th>
                    <th>Kode Booking</th>
                    <th>Pemohon</th>
                    <th>Keputusan</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($decisionHistory as $item)
                <tr>
                    <td data-label="Waktu" class="xs muted nowrap">{{ $item->decided_at?->format('d M Y, H:i') }}</td>
                    <td data-label="Kode" class="mono strong">{{ $item->booking?->booking_code ?? '-' }}</td>
                    <td data-label="Pemohon" class="cell-main xs">{{ $item->booking?->user?->name ?? '-' }}</td>
                    <td data-label="Keputusan">
                        <span class="badge {{ $item->decision === 'approved' ? 'badge-green' : 'badge-red' }}">
                            {{ $item->decision === 'approved' ? 'Disetujui' : 'Ditolak' }}
                        </span>
                    </td>
                    <td data-label="Catatan" class="xs muted">{{ $item->notes ?: '—' }}</td>
                </tr>
                @empty
                <tr class="empty-row">
                    <td colspan="5">Belum ada riwayat keputusan persetujuan.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- Reject Modal -->
<div id="headRejectModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="headRejectTitle">
    <div class="modal__panel">
        <div class="modal__head">
            <div>
                <h3 id="headRejectTitle" class="modal__title">Tolak Pengajuan (Tahap 1)</h3>
                <p id="headRejectInfo" class="modal__sub"></p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-modal-close aria-label="Tutup">
                <i data-lucide="x" class="ic"></i>
            </button>
        </div>
        <form id="headRejectForm" method="POST" action="">
            @csrf
            @method('PATCH')
            <div class="modal__body">
                <div class="field">
                    <label for="headRejectReason" class="label">Alasan Penolakan (Wajib)</label>
                    <textarea id="headRejectReason" name="rejection_reason" rows="3" required
                              placeholder="Tuliskan alasan penolakan Kepala Divisi..."
                              class="textarea"></textarea>
                </div>
            </div>
            <div class="modal__foot">
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-danger">Konfirmasi Tolak</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openHeadRejectModal(actionUrl, code, destination) {
        var form = document.getElementById('headRejectForm');
        form.reset();
        form.action = actionUrl;
        document.getElementById('headRejectInfo').textContent = code + ' — Tujuan: ' + destination;
        window.NF.openModal('headRejectModal');
    }

    document.addEventListener('click', function (e) {
        var target = e.target && e.target.nodeType === 1 ? e.target : e.target?.parentElement;
        var btn = target && target.closest ? target.closest('[data-head-reject-btn]') : null;
        if (!btn) return;
        openHeadRejectModal(btn.dataset.action || '', btn.dataset.code || '', btn.dataset.destination || '');
    });
</script>
@endpush
