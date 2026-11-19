# Pembagian bobot saat membuat tugas dan Status Hari Ini

Tidak ada migration atau seeder tambahan untuk perubahan ini. Migrasi `2026_11_19_000001_add_numeric_scoring_to_tasks.php` merupakan perubahan penilaian proporsional sebelumnya dan tetap diperlukan bila belum terpasang. Jalankan build aset seperti biasa; panduan daring/Markdown diperbarui, PDF terbitan tidak diubah otomatis.

Kadiv/Superadmin memilih bulan, divisi, penerima, dan satu bobot default tugas baru. Pratinjau POST `/tasks/weight-plan` mengelompokkan penerima berdasarkan role efektif, jatah, tugas lama, dan bobotnya. Periksa nama anggota kelompok yang berbeda; sistem tidak membagi bobot secara otomatis. Buka **Sesuaikan Bobot Lama** untuk mengubah satu pembagian bagi semua anggota kelompok. Contoh: 205 FO, jatah 20%, tugas lama 20%, tugas baru 5% → ubah tugas lama menjadi 15%.

Pembuatan biasa dapat dilakukan bertahap selama tidak melebihi jatah. Bila memakai penyesuaian massal, semua kelompok harus tepat sesuai jatah, tanpa bobot kosong. Komposisi yang belum tersedia harus dilengkapi sebelum penyesuaian. Periode legacy memakai 100% dikurangi bobot di luar divisi terpilih. Perubahan bulan sebelumnya hanya oleh Superadmin; bulan final tidak dapat diubah. Alur pembuatan Direktur/Ketua serta API panduan lama dipertahankan.

Server membangun ulang kelompok dan memeriksa fingerprint, hak akses, komposisi, serta status tugas/penerima di dalam transaksi. Data pratinjau yang berubah ditolak tanpa membuat tugas. Hanya `task_assignees.weight_percent` pada penerima/divisi/bulan terpilih yang diubah; `tasks.default_weight` tugas lama, target, laporan, keputusan, dan divisi/orang lain tetap utuh. Kontribusi seluruh bulan mengikuti bobot baru, termasuk laporan diterima. Pembuatan tugas, penugasan, perubahan bobot, dan audit `weight_rebalanced` disimpan atau dibatalkan bersama. Audit menghubungkan penyesuaian dengan ID tugas baru.

Tugas Saya menampilkan **Perlu Dikerjakan → Status Hari Ini → Akan Datang**, kemudian Tugas Tambahan pada mobile. Desktop menaruh Akan Datang di kolom samping. Status Hari Ini memakai pagination database 5 laporan, filter terpisah `today_status`/`today_page`, dan ringkasan semua laporan hari ini. Nilai nol atau checklist Tidak selesai tetap dihitung sebagai isian. Tugas harian mengikuti tanggal entry; Sekali/Kumulatif mengikuti tanggal kirim. Tanggal keputusan tidak dianggap tanggal kirim. Entri legacy Sekali/Kumulatif tanpa tanggal kirim hanya memakai tanggal perubahan saat masih pending.

Laporan tetap tampil pada hari tersebut setelah diterima/tidak diterima atau penugasan dibekukan. Koreksi mengikuti izin pengisian yang sudah ada, pada hari yang sama sebelum keputusan. Laporan lama yang masih menunggu ditampilkan sebagai pengingat per bulan KPI (`tasks.period_end`) menuju KPI Saya; penugasan nonaktif/final atau bulan final dikecualikan. Riwayat lengkap tetap berada di KPI Saya dan tidak dipindah/dihapus. Pilihan bulan Tugas Tambahan dan Akan Datang tetap mengikuti alur sebelumnya.

Uji pengembangan memakai SQLite `:memory:` dan identitas sintetis, tanpa menulis data pengguna sebenarnya:

```sh
php vendor/bin/pest tests/Unit/KpiTaskWorkflowTest.php
node --test tests/js/task-weight-plan.test.mjs
npm run build
php docs/modul-pengguna/capture-fixtures.php
node docs/modul-pengguna/capture-browser.mjs --verify-weight-board --visual-review
```
