# Matriks Rencana & Hasil Pengujian (`J.620100.033.02` & `J.620100.034.02`)

Jalankan dengan perintah: `php artisan test --testdox`

| ID | Jenis | Skenario | Masalah Bisnis Terpecahkan | Target |
| :--- | :--- | :--- | :--- | :--- |
| UT-01 | Unit (Positive) | Jadwal kosong (08:00-10:00 vs 13:00-16:00) | #1 Anti double booking | PASS |
| UT-02 | Unit (Negative) | Bentrok penuh (identik & melingkupi) | #1 Anti double booking | PASS |
| UT-03 | Unit (Negative) | Bentrok sebagian awal & akhir | #1 Anti double booking | PASS |
| UT-04 | Unit (Boundary) | Jadwal berdempetan tepat di batas jam (10:00-12:00 vs 12:00-14:00) | #1 Anti double booking | PASS |
| UT-05 | Unit (Negative) | Jam selesai <= jam mulai | #3 Validasi data jadwal | PASS |
| UT-06 | Unit (Pos/Neg) | Perhitungan persentase utilisasi (0, 55, 5, -4 jam) | #5 Monitoring utilisasi | PASS |
| IT-01 | Integration | Karyawan login -> ajukan booking -> hilang dari list tersedia | #1, #2, #3 | PASS |
| IT-02 | Integration | Karyawan akses dashboard/ekspor Admin -> 403 Forbidden | #3, #4 Keamanan RBAC | PASS |
| IT-03 | Integration | Admin approve -> laporan divisi & utilisasi berubah akurat | #4, #5 Laporan & utilisasi | PASS |
