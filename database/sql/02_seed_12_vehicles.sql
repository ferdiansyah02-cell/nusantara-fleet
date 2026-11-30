USE nusantara_fleet;

INSERT INTO divisions (id, code, name) VALUES
(1, 'OPS', 'Operasional & Logistik'),
(2, 'SLS', 'Penjualan & Kemitraan'),
(3, 'FIN', 'Keuangan & Umum'),
(4, 'ITD', 'Teknologi Informasi');

INSERT INTO users (id, division_id, employee_code, name, email, password, role, phone, is_active) VALUES
(1, 1, 'ADM-001', 'Budi Santoso',    'admin@nusantaralogistik.co.id',        '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',    '081210000001', 1),
(2, 1, 'EMP-001', 'Rina Wijaya',     'rina.wijaya@nusantaralogistik.co.id',  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', '081210000002', 1),
(3, 2, 'EMP-002', 'Dimas Pratama',   'dimas.pratama@nusantaralogistik.co.id','$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', '081210000003', 1),
(4, 2, 'EMP-003', 'Siti Rahmawati',  'siti.rahmawati@nusantaralogistik.co.id','$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','employee', '081210000004', 1),
(5, 3, 'EMP-004', 'Hendra Kusuma',   'hendra.kusuma@nusantaralogistik.co.id','$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', '081210000005', 1),
(6, 4, 'EMP-005', 'Aulia Putri',     'aulia.putri@nusantaralogistik.co.id',  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', '081210000006', 1);

INSERT INTO vehicles (id, plate_number, name, type, brand, year, capacity, current_odometer, status) VALUES
(1,  'B 1021 NLG', 'Toyota Avanza 1.5 G',         'mobil_dinas',  'Toyota',     2023, 7, 24500, 'available'),
(2,  'B 1022 NLG', 'Toyota Avanza 1.5 G',         'mobil_dinas',  'Toyota',     2023, 7, 21300, 'available'),
(3,  'B 1023 NLG', 'Mitsubishi Xpander Exceed',   'mobil_dinas',  'Mitsubishi', 2024, 7, 15200, 'available'),
(4,  'B 1024 NLG', 'Toyota Kijang Innova Zenix',  'mobil_dinas',  'Toyota',     2024, 7, 12800, 'available'),
(5,  'B 1025 NLG', 'Honda BR-V E CVT',            'mobil_dinas',  'Honda',      2023, 7, 18900, 'available'),
(6,  'B 1026 NLG', 'Suzuki Ertiga GX',            'mobil_dinas',  'Suzuki',     2022, 7, 34100, 'maintenance'),
(7,  'B 9101 NLG', 'Daihatsu Gran Max Blind Van', 'van_logistik', 'Daihatsu',   2023, 2, 42150, 'available'),
(8,  'B 9102 NLG', 'Daihatsu Gran Max Blind Van', 'van_logistik', 'Daihatsu',   2023, 2, 39800, 'available'),
(9,  'B 9103 NLG', 'Suzuki Carry Box',            'van_logistik', 'Suzuki',     2022, 2, 51200, 'available'),
(10, 'B 9104 NLG', 'Mitsubishi L300 Box',         'van_logistik', 'Mitsubishi', 2022, 3, 58400, 'available'),
(11, 'B 9105 NLG', 'Isuzu Traga Blind Van',       'van_logistik', 'Isuzu',      2024, 3, 19600, 'available'),
(12, 'B 9106 NLG', 'Toyota HiAce Commuter',       'van_logistik', 'Toyota',     2024, 15, 16400, 'available');

INSERT INTO bookings (
    id, booking_code, user_id, vehicle_id, division_id, driver_name,
    purpose, destination, start_time, end_time, status, approved_by, approved_at, rejection_reason
) VALUES
(1, 'BK-202611-0001', 2, 7, 1, 'Rina Wijaya',    'Pengiriman sampel kargo ke gudang Marunda', 'Kawasan Industri Marunda',     '2026-11-03 08:00:00', '2026-11-03 16:00:00', 'completed', 1, '2026-11-02 15:00:00', NULL),
(2, 'BK-202611-0002', 3, 1, 2, 'Dimas Pratama',  'Kunjungan klien kontrak tahunan',           'SCBD Jakarta Selatan',         '2026-11-05 09:00:00', '2026-11-05 14:00:00', 'completed', 1, '2026-11-04 16:30:00', NULL),
(3, 'BK-202611-0003', 4, 4, 2, 'Siti Rahmawati', 'Presentasi tender logistik',                'Kawasan Industri Cikarang',    '2026-11-10 07:30:00', '2026-11-10 17:30:00', 'completed', 1, '2026-11-09 14:00:00', NULL),
(4, 'BK-202611-0004', 5, 2, 3, 'Hendra Kusuma',  'Pengantaran dokumen pajak & audit',         'KPP Madya Jakarta Pusat',      '2026-11-12 08:30:00', '2026-11-12 12:30:00', 'completed', 1, '2026-11-11 16:00:00', NULL),
(5, 'BK-202611-0005', 2, 7, 1, 'Agus Supriyadi', 'Distribusi paket dokumen pelabuhan',        'Pelabuhan Tanjung Priok',      '2026-11-18 08:00:00', '2026-11-18 13:00:00', 'approved',  1, '2026-11-17 11:00:00', NULL),
(6, 'BK-202611-0006', 3, 1, 2, 'Dimas Pratama',  'Survey lokasi gudang mitra',                'Bekasi Timur',                 '2026-11-18 10:00:00', '2026-11-18 16:00:00', 'pending',   NULL, NULL, NULL),
(7, 'BK-202611-0007', 4, 3, 2, 'Siti Rahmawati', 'Dinas luar kota cabang Bandung',            'Bandung, Jawa Barat',          '2026-11-20 07:00:00', '2026-11-21 19:00:00', 'approved',  1, '2026-11-18 09:00:00', NULL),
(8, 'BK-202611-0008', 5, 5, 3, 'Hendra Kusuma',  'Pengambilan berkas bank (dibatalkan)',      'Thamrin Jakarta Pusat',        '2026-11-19 09:00:00', '2026-11-19 11:00:00', 'cancelled', NULL, NULL, NULL);

INSERT INTO vehicle_logs (
    vehicle_id, booking_id, recorded_by, log_type,
    odometer_start, odometer_end, fuel_level, condition_status, notes, logged_at
) VALUES
(7, 1, 1, 'returned',    42085, 42150, 'three_quarters', 'good',         'Pengembalian tepat waktu, unit bersih',        '2026-11-03 16:10:00'),
(1, 2, 1, 'returned',    24468, 24500, 'full',           'good',         'BBM diisi penuh kembali',                      '2026-11-05 14:15:00'),
(4, 3, 1, 'returned',    12690, 12800, 'half',           'good',         'Perjalanan tol lancar tanpa kendala',          '2026-11-10 17:40:00'),
(2, 4, 1, 'returned',    21275, 21300, 'three_quarters', 'minor_damage', 'Goresan halus pada bumper belakang kiri',      '2026-11-12 12:45:00'),
(6, NULL, 1, 'maintenance', 34100, 34100, 'half',        'minor_damage', 'Servis berkala 35.000 km & ganti kampas rem',  '2026-11-15 09:00:00');
