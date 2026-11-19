# Penilaian proporsional dan pemantauan tugas

Pembaruan 19 November 2026 menambahkan satu migrasi, tanpa seeder:

```sh
php artisan migrate:status
php artisan migrate --path=database/migrations/2026_11_19_000001_add_numeric_scoring_to_tasks.php --force
npm ci
npm run build
php artisan optimize:clear
```

Selesaikan migrasi sebelumnya terlebih dahulu bila server tertinggal. Kolom baru `tasks.numeric_scoring` menyimpan `threshold` atau `proportional`; default database `threshold` mempertahankan nilai tugas lama. Form tugas baru memilih proporsional secara default untuk angka harian/sekali. Menyalin template mempertahankan metode template yang dipilih. Mode penilaian mengikuti penguncian pengaturan inti sesudah ada isian/keputusan. Target proporsional wajib positif, termasuk ketika mengubah target personal.

Koreksi angka oleh penilai dilakukan sebelum keputusan, bersama alasan wajib. Koreksi dan keputusan disimpan dalam satu transaksi per laporan. Audit menggunakan `task_status_logs` yang sudah ada, sehingga tidak memerlukan tabel atau seeder baru. Pengiriman keputusan massal mempertahankan perilaku per laporan: baris yang berhasil tersimpan; baris gagal tetap menunggu dan dilaporkan sebagai kesalahan. Setelah keputusan, gunakan koreksi Superadmin sesuai kewenangan dan penguncian bulan.

`/tasks/{id}` menampilkan status laporan terpisah dari nilai; daftar penerima dipaginasi 15 orang. `/tugas-diberikan` memiliki filter penerima/bobot dan daftar tugas. Superadmin mendapat kelompok role/pembuat; tugas baru dimuat ketika nama dibuka. Endpoint pembuat tetap membutuhkan akun Superadmin.

`/validation` mempertahankan alur cek AM dan keputusan Korwil, timezone serta jendela waktu. Default seluruh cabang dengan 25 laporan, pilihan maksimal 50. Penghitungan jumlah memakai agregat status, tidak lagi count pada join pengurutan. Filter tanggal menggunakan kolom DATE langsung agar dapat memakai indeks `idx_report_filter` yang sudah ada. Tidak ada migrasi indeks tambahan. Daftar tetap menampilkan semua slot melalui pagination, bukan hanya laporan terakhir tiap FO.

Pencarian nama/username Rekonsiliasi KPI menyaring hasil setelah pembatasan akses. Ekspor dan ringkasan mengikuti pencarian; sumber penilaian bawahan, snapshot, dan cakupan penguncian sebulan penuh tetap sama. Panduan daring dan Markdown sudah diperbarui; PDF yang sudah diterbitkan tidak diganti otomatis.

Pemeriksaan pengembangan memakai database SQLite `:memory:` dan identitas sintetis:

```sh
php vendor/bin/pest --testsuite=Unit
php vendor/bin/pest tests/Feature/ValidationListingTest.php tests/Feature/LiveSearchTest.php tests/Feature/AttendanceSubmissionTest.php
node --test tests/js/*.test.mjs
php docs/modul-pengguna/capture-fixtures.php
node docs/modul-pengguna/capture-browser.mjs --verify-management --visual-review
```

Fixture performa memuat 4.000 laporan, memeriksa jumlah query, batas halaman, urutan/kelengkapan slot, statistik, filter, dan akses cabang. Waktu lokal merupakan pengukuran fixture, bukan jaminan waktu respons server produksi; periksa kembali dengan volume data dan infrastruktur server sebenarnya setelah pemasangan.
