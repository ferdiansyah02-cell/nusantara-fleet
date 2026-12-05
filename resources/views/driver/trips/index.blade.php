@extends('layouts.app')

@section('title', 'Portal Pengemudi — Jadwal & Check-In/Out')

@section('content')
@php
    $activeTrips = $trips->where('status', 'approved')->count();
    $completedTrips = $trips->where('status', 'completed')->count();
@endphp

<!-- Driver Profile & License Status Banner -->
<section class="bg-gradient-to-r from-slate-900 via-cyan-950 to-slate-900 rounded-2xl p-6 text-white shadow-sm">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
        <div class="space-y-1.5">
            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-cyan-300 uppercase tracking-wider">
                <i data-lucide="compass" class="w-3.5 h-3.5"></i>
                Portal Pengemudi Pool
                @if($driver?->branch)
                    &bull; {{ $driver->branch->name }} ({{ $driver->branch->code }})
                @endif
            </span>
            <h1 class="text-2xl font-bold tracking-tight">{{ auth()->user()->name }}</h1>
            @if($driver)
                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-300 pt-1">
                    <span class="px-2.5 py-0.5 rounded-md bg-white/10 font-mono font-semibold text-white">
                        {{ $driver->license_type }} &bull; {{ $driver->license_number }}
                    </span>
                    <span>Berlaku s.d. <strong>{{ $driver->license_expiry->format('d M Y') }}</strong></span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase {{ $driver->status === 'on_duty' ? 'bg-amber-400/20 text-amber-200' : 'bg-emerald-400/20 text-emerald-200' }}">
                        {{ $driver->status }}
                    </span>
                </div>
            @endif
        </div>
        <div class="grid grid-cols-2 gap-3 shrink-0">
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center">
                <p class="text-xl font-extrabold text-cyan-300">{{ $activeTrips }}</p>
                <p class="text-[11px] text-slate-300">Jadwal Aktif</p>
            </div>
            <div class="bg-white/10 border border-white/10 rounded-xl px-4 py-3 text-center">
                <p class="text-xl font-extrabold text-emerald-300">{{ $completedTrips }}</p>
                <p class="text-[11px] text-slate-300">Selesai</p>
            </div>
        </div>
    </div>
</section>

<!-- Assigned Trips Table -->
<section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
        <div>
            <h2 class="text-base font-bold text-slate-900">Jadwal Penugasan Perjalanan</h2>
            <p class="text-xs text-slate-500">Lakukan Check-Out saat keberangkatan (catat KM awal) dan Check-In saat kembali.</p>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left min-w-[820px]">
            <thead class="bg-slate-50 text-slate-500 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">Kode</th>
                    <th class="px-6 py-3.5 font-semibold">Unit Kendaraan</th>
                    <th class="px-6 py-3.5 font-semibold">Pemohon &amp; Divisi</th>
                    <th class="px-6 py-3.5 font-semibold">Jadwal &amp; Tujuan</th>
                    <th class="px-6 py-3.5 font-semibold">Status</th>
                    <th class="px-6 py-3.5 font-semibold text-right">Aksi Pengemudi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($trips as $trip)
                <tr class="hover:bg-slate-50/80">
                    <td class="px-6 py-4 font-mono text-xs font-bold text-slate-900">{{ $trip->booking_code }}</td>
                    <td class="px-6 py-4">
                        <span class="font-mono text-xs font-bold text-slate-900">{{ $trip->vehicle->plate_number }}</span>
                        <span class="block text-xs text-slate-500">{{ $trip->vehicle->name }}</span>
                        <span class="block text-[11px] text-slate-400">Odometer: {{ number_format($trip->vehicle->current_odometer) }} km</span>
                    </td>
                    <td class="px-6 py-4 text-xs">
                        <span class="font-semibold text-slate-900">{{ $trip->user->name }}</span>
                        <span class="block text-slate-500">{{ $trip->division->name }}</span>
                    </td>
                    <td class="px-6 py-4 text-xs">
                        <span class="font-medium text-slate-800">{{ $trip->start_time->format('d M Y H:i') }} – {{ $trip->end_time->format('d M Y H:i') }}</span>
                        <span class="block text-slate-600 font-medium">{{ $trip->destination }}</span>
                        <span class="block text-slate-400">{{ $trip->purpose }}</span>
                    </td>
                    <td class="px-6 py-4">
                        @if($trip->status === 'approved' && $trip->checkoutLog)
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-cyan-50 text-cyan-700 border border-cyan-200">
                                ON TRIP (KM {{ number_format($trip->checkoutLog->odometer_start) }})
                            </span>
                        @else
                            <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold uppercase border {{ $trip->status === 'approved' ? 'bg-blue-50 text-blue-700 border-blue-200' : ($trip->status === 'completed' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200') }}">
                                {{ $trip->status }}
                            </span>
                        @endif
                    </td>
                    <td class="px-6 py-4 text-right">
                        @if($trip->status === 'approved' && !$trip->checkoutLog)
                            <button type="button"
                                    onclick="openCheckOutModal('{{ route('driver.trips.checkout', $trip) }}', '{{ $trip->booking_code }}', '{{ $trip->vehicle->plate_number }}', {{ $trip->vehicle->current_odometer }})"
                                    class="inline-flex items-center gap-1.5 bg-cyan-600 hover:bg-cyan-700 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold">
                                <i data-lucide="play" class="w-3.5 h-3.5"></i> Check-Out (KM Awal)
                            </button>
                        @elseif($trip->status === 'approved' && $trip->checkoutLog)
                            <button type="button"
                                    onclick="openCheckInModal('{{ route('driver.trips.checkin', $trip) }}', '{{ $trip->booking_code }}', '{{ $trip->vehicle->plate_number }}', {{ $trip->checkoutLog->odometer_start }})"
                                    class="inline-flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold">
                                <i data-lucide="flag" class="w-3.5 h-3.5"></i> Check-In (Selesai)
                            </button>
                        @elseif($trip->returnLog)
                            <span class="text-xs font-semibold text-emerald-700">+{{ number_format($trip->returnLog->distance_km) }} km</span>
                        @else
                            <span class="text-xs text-slate-400">Menunggu Approval</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-10 text-center text-slate-500 text-sm">
                        Belum ada jadwal penugasan perjalanan untuk Anda.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- Check-Out Modal -->
<div id="checkOutModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Check-Out Keberangkatan</h3>
            <button type="button" onclick="document.getElementById('checkOutModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <p id="checkOutInfo" class="text-xs text-slate-500"></p>
        <form id="checkOutForm" method="POST" action="" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Odometer Awal (KM)</label>
                <input id="checkOutOdoInput" type="number" name="start_odometer" required
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Catatan Awal (Opsional)</label>
                <input type="text" name="notes" placeholder="Kondisi unit siap jalan..."
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('checkOutModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-700 text-white text-sm font-semibold">Mulai Perjalanan</button>
            </div>
        </form>
    </div>
</div>

<!-- Check-In Modal -->
<div id="checkInModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900">Check-In Pengembalian Kendaraan</h3>
            <button type="button" onclick="document.getElementById('checkInModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <p id="checkInInfo" class="text-xs text-slate-500"></p>
        <form id="checkInForm" method="POST" action="" class="space-y-3.5">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Odometer Akhir (KM)</label>
                <input id="checkInOdoInput" type="number" name="end_odometer" required
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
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
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Catatan Kondisi</label>
                <input type="text" name="notes" placeholder="Catatan perjalanan / kondisi akhir..."
                       class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('checkInModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold">Simpan Check-In</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openCheckOutModal(url, code, plate, odo) {
        document.getElementById('checkOutForm').action = url;
        document.getElementById('checkOutInfo').textContent = `${code} | ${plate} (Odometer tercatat: ${odo.toLocaleString('id-ID')} km)`;
        const input = document.getElementById('checkOutOdoInput');
        input.min = String(odo);
        input.value = String(odo);
        document.getElementById('checkOutModal').classList.remove('hidden');
    }

    function openCheckInModal(url, code, plate, startOdo) {
        document.getElementById('checkInForm').action = url;
        document.getElementById('checkInInfo').textContent = `${code} | ${plate} (KM Awal: ${startOdo.toLocaleString('id-ID')} km)`;
        const input = document.getElementById('checkInOdoInput');
        input.min = String(startOdo);
        input.value = String(startOdo + 30);
        document.getElementById('checkInModal').classList.remove('hidden');
    }
</script>
@endpush
