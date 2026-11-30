USE nusantara_fleet;

-- DQL 1: Pencarian kendaraan tersedia pada rentang waktu tertentu
SET @req_start = '2026-11-18 09:00:00';
SET @req_end   = '2026-11-18 15:00:00';

SELECT v.id, v.plate_number, v.name, v.type, v.capacity, v.current_odometer
FROM vehicles v
WHERE v.status = 'available'
  AND NOT EXISTS (
      SELECT 1
      FROM bookings b
      WHERE b.vehicle_id = v.id
        AND b.status IN ('pending', 'approved')
        AND b.start_time < @req_end
        AND b.end_time   > @req_start
  )
ORDER BY v.type ASC, v.name ASC;

-- DQL 2: Laporan total peminjaman & durasi per divisi (termasuk 0 peminjaman)
SET @period_start = '2026-11-01 00:00:00';
SET @period_end   = '2026-12-01 00:00:00';

SELECT
    d.code AS kode_divisi,
    d.name AS nama_divisi,
    COUNT(b.id) AS total_peminjaman,
    COALESCE(ROUND(SUM(TIMESTAMPDIFF(MINUTE, b.start_time, b.end_time)) / 60, 2), 0.00) AS total_durasi_jam,
    COALESCE(SUM(vl.distance_km), 0) AS total_jarak_km
FROM divisions d
LEFT JOIN bookings b
    ON b.division_id = d.id
    AND b.status IN ('approved', 'completed')
    AND b.start_time >= @period_start
    AND b.start_time <  @period_end
LEFT JOIN vehicle_logs vl
    ON vl.booking_id = b.id
    AND vl.log_type = 'returned'
GROUP BY d.id, d.code, d.name
ORDER BY total_peminjaman DESC, d.name ASC;

-- DQL 3: Persentase utilisasi masing-masing kendaraan dalam satu bulan
SET @month_start     = '2026-11-01 00:00:00';
SET @month_end       = '2026-12-01 00:00:00';
SET @available_hours = 220.0;

SELECT
    v.plate_number,
    v.name AS nama_kendaraan,
    v.type AS jenis,
    v.status AS status_saat_ini,
    COUNT(b.id) AS frekuensi_pakai,
    COALESCE(
        ROUND(
            SUM(TIMESTAMPDIFF(MINUTE, GREATEST(b.start_time, @month_start), LEAST(b.end_time, @month_end))) / 60,
            2
        ),
        0.00
    ) AS total_jam_pakai,
    COALESCE(
        ROUND(
            (SUM(TIMESTAMPDIFF(MINUTE, GREATEST(b.start_time, @month_start), LEAST(b.end_time, @month_end))) / 60 / @available_hours) * 100,
            2
        ),
        0.00
    ) AS persentase_utilisasi
FROM vehicles v
LEFT JOIN bookings b
    ON b.vehicle_id = v.id
    AND b.status IN ('approved', 'completed')
    AND b.start_time < @month_end
    AND b.end_time   > @month_start
GROUP BY v.id, v.plate_number, v.name, v.type, v.status
ORDER BY persentase_utilisasi DESC, v.plate_number ASC;
