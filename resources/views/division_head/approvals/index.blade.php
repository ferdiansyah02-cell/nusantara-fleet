@extends('layouts.app')

@section('title', 'Portal Kepala Divisi — Persetujuan Berjenjang')

@section('content')
@php
    $user = auth()->user();
    $approvedHistoryCount = $decisionHistory->where('decision', 'approved')->count();
    $rejectedHistoryCount = $decisionHistory->where('decision', 'rejected')->count();
@endphp

<!-- Header Banner -->
<section class="bg-gradient-to-r from-slate-900 via-amber-950 to-slate-900 rounded-2xl p-6 text-white shadow-sm">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
        <div class="space-y-1">
            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-300 uppercase tracking-wider">
                <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                Persetujuan Tahap 1 &bull; {{ $user->division->name ?? 'Divisi' }}
                @if($user->branch)
                    &bull; {{ $user->branch->name }}
                @endif
            </span>
            <h1 class="text-2xl font-bold tracking-tight">Antrean Persetujuan Kepala Divisi</h1>
            <p class="text-sm text-slate-300">
                Verifikasi peminjaman berdurasi &gt; 6 jam atau perjalanan dinas lintas hari sebelum diteruskan ke Admin Armada.
            </p>
        </div>
        <div class="grid grid-cols-3 gap-3 shrink-0">
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center">
                <p class="text-xl font-extrabold text-amber-300">{{ $pendingQueue->count() }}</p>
                <p class="text-[11px] text-slate-300">Menunggu</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center">
                <p class="text-xl font-extrabold text-emerald-300">{{ $approvedHistoryCount }}</p>
                <p class="text-[11px] text-slate-300">Disetujui</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center">
                <p class="text-xl font-extrabold text-rose-300">{{ $rejectedHistoryCount }}</p>
                <p class="text-[11px] text-slate-300">Ditolak</p>
            </div>
        </div>
    </div>
</section>

<!-- Pending Stage 1 Queue -->
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
        <div class="flex items-center gap-2.5">
            <i data-lucide="clock" class="w-5 h-5 text-amber-600"></i>
            <h2 class="text-base font-bold text-slate-900">Antrean Menunggu Persetujuan Tahap 1 ({{ $pendingQueue->count() }})</h2>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left min-w-[820px]">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">Kode</th>
                    <th class="px-6 py-3.5 font-semibold">Pemohon</th>
                    <th class="px-6 py-3.5 font-semibold">Kendaraan &amp; Pengemudi</th>
                    <th class="px-6 py-3.5 font-semibold">Jadwal &amp; Durasi</th>
                    <th class="px-6 py-3.5 font-semibold">Tujuan &amp; Keperluan</th>
                    <th class="px-6 py-3.5 font-semibold text-right">Keputusan Kadiv</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($pendingQueue as $booking)
                @php
                    $durationHours = round($booking->start_time->diffInMinutes($booking->end_time) / 60, 1);
                @endphp
                <tr class="hover:bg-slate-50/80">
                    <td class="px-6 py-4 font-mono text-xs font-bold text-slate-900">{{ $booking->booking_code }}</td>
                    <td class="px-6 py-4">
                        <span class="font-semibold text-xs text-slate-900">{{ $booking->user->name }}</span>
                        <span class="block text-[11px] text-slate-500">{{ $booking->user->employee_code }}</span>
                    </td>
                    <td class="px-6 py-4">
                        <span class="font-mono text-xs font-bold text-slate-900">{{ $booking->vehicle->plate_number }}</span>
                        <span class="block text-xs text-slate-500">{{ $booking->vehicle->name }}</span>
                        <span class="block text-[11px] text-blue-600">Pengemudi: {{ $booking->driver_name }}</span>
                    </td>
                    <td class="px-6 py-4 text-xs">
                        <span class="font-medium text-slate-800">{{ $booking->start_time->format('d M Y H:i') }}</span>
                        <span class="block text-slate-500">s.d. {{ $booking->end_time->format('d M Y H:i') }}</span>
                        <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                            {{ $durationHours }} jam {{ !$booking->start_time->isSameDay($booking->end_time) ? '(Lintas Hari)' : '' }}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-xs">
                        <span class="font-semibold text-slate-800">{{ $booking->destination }}</span>
                        <span class="block text-slate-500">{{ $booking->purpose }}</span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <div class="inline-flex items-center gap-2">
                            <form method="POST" action="{{ route('division-head.approvals.approve', $booking) }}" class="inline-flex items-center gap-1.5">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="notes" placeholder="Catatan opsional..."
                                       class="w-36 border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs">
                                <button type="submit"
                                        class="inline-flex items-center gap-1 bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-lg text-xs font-semibold">
                                    <i data-lucide="check" class="w-3.5 h-3.5"></i> Setujui
                                </button>
                            </form>
                            <button type="button"
                                    onclick="openHeadRejectModal('{{ route('division-head.approvals.reject', $booking) }}', '{{ $booking->booking_code }}', '{{ addslashes($booking->destination) }}')"
                                    class="inline-flex items-center gap-1 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 px-3 py-1.5 rounded-lg text-xs font-semibold">
                                <i data-lucide="x" class="w-3.5 h-3.5"></i> Tolak
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-10 text-center text-slate-500 text-sm">
                        Tidak ada pengajuan yang menunggu persetujuan Kepala Divisi saat ini.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- Decision Audit History -->
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-base font-bold text-slate-900">Riwayat Keputusan Persetujuan Divisi</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left min-w-[680px]">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-6 py-3">Waktu Keputusan</th>
                    <th class="px-6 py-3">Kode Booking</th>
                    <th class="px-6 py-3">Pemohon</th>
                    <th class="px-6 py-3">Keputusan</th>
                    <th class="px-6 py-3">Catatan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($decisionHistory as $item)
                <tr>
                    <td class="px-6 py-3 text-xs text-slate-600">{{ $item->decided_at?->format('d M Y, H:i') }}</td>
                    <td class="px-6 py-3 font-mono text-xs font-semibold">{{ $item->booking?->booking_code }}</td>
                    <td class="px-6 py-3 text-xs font-medium text-slate-800">{{ $item->booking?->user?->name }}</td>
                    <td class="px-6 py-3">
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase {{ $item->decision === 'approved' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                            {{ $item->decision }}
                        </span>
                    </td>
                    <td class="px-6 py-3 text-xs text-slate-600">{{ $item->notes ?: '—' }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-6 py-8 text-center text-slate-400 text-xs">Belum ada riwayat keputusan.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- Reject Modal -->
<div id="headRejectModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Tolak Pengajuan (Tahap 1)</h3>
            <button type="button" onclick="document.getElementById('headRejectModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <p id="headRejectInfo" class="text-xs text-slate-500"></p>
        <form id="headRejectForm" method="POST" action="" class="space-y-4">
            @csrf
            @method('PATCH')
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Alasan Penolakan (Wajib)</label>
                <textarea name="rejection_reason" rows="3" required
                          placeholder="Tuliskan alasan penolakan Kepala Divisi..."
                          class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-rose-500 focus:outline-none"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('headRejectModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-medium text-slate-700">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold">Konfirmasi Tolak</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openHeadRejectModal(actionUrl, code, destination) {
        document.getElementById('headRejectForm').action = actionUrl;
        document.getElementById('headRejectInfo').textContent = `${code} — Tujuan: ${destination}`;
        document.getElementById('headRejectModal').classList.remove('hidden');
    }
</script>
@endpush
