# Modul PDF pengguna

Modul tersedia untuk **FO, Kadiv, AM, Korwil, Direktur, Staff, dan Superadmin**, versi 1.3. PDF A4 memakai logo aplikasi, alur per role, gambar tampilan dengan data contoh, daftar isi bertaut, dan nomor halaman. Langkah utama ada di depan; contoh pengaturan dan arti pilihan lanjutan dikelompokkan setelahnya. Modul Superadmin berfokus pada operasional KPI.

## Penggunaan di aplikasi

- Pengguna membuka **Panduan Sistem → Modul PDF → Unduh Modul [role]**. Tombol hanya muncul bila PDF role itu tersedia.
- Pengguna multi-role mendapat modul sesuai role yang dimiliki. Manager tanpa Korwil mendapat AM; manager dengan Korwil mendapat Korwil. Ketua terpisah dari Direktur. Tiga role Direktur berbagi modul Direktur.
- Superadmin membuka **Admin Sistem → Modul Panduan**, memilih kartu role, mengisi versi, lalu mengunggah PDF maksimal 20 MB. Tidak perlu deploy untuk mengganti dokumen.
- FO dan Kadiv diterbitkan pada pemasangan awal, kemudian AM/Korwil/Direktur, dan terakhir Staff/Superadmin. Ketua dan Owner tetap **Belum tersedia** sampai modulnya disiapkan dan diterbitkan.
- File baru disimpan privat, kemudian metadata diganti dalam transaksi. File lama dibersihkan setelah transaksi berhasil. Kegagalan penyimpanan tidak mengganti modul aktif. Setiap role mempunyai satu slot aktif, tanpa arsip versi pada UI.
- Tautan unduhan tetap dan memerlukan login serta role yang sesuai. Unduhan selalu menyajikan file aktif, tanpa membuat ulang PDF. Superadmin dapat memeriksa unduhan seluruh role pada halaman pengelolaan.

## Sumber yang dapat diedit

| Bagian | Lokasi |
| --- | --- |
| Alur dan contoh pengaturan bersama panduan daring | `resources/guides/flows.php`, `resources/guides/kpi.php` |
| Pemilihan isi dan penyesuaian khusus PDF | `app/Support/GuidePdfDocument.php` |
| Tata letak PDF | `resources/views/guide-modules/pdf/` |
| Gambar UI dari data contoh | `docs/modul-pengguna/gambar/` |
| PDF siap dibagikan | `docs/modul-pengguna/output/` |
| Data contoh untuk gambar | `capture-fixtures.php` |
| Tambahan data contoh AM/Korwil/Direktur | `capture-role-fixtures.php` (dijalankan melalui `capture-fixtures.php`) |
| Tambahan data contoh Staff/Superadmin | `capture-staff-admin-fixtures.php` (dijalankan melalui `capture-fixtures.php`) |
| Pengambil gambar browser | `capture-browser.mjs` |

Contoh bobot menggunakan Tugas 40 dan Hasil 60 **dalam divisi**, bukan Tugas 10 dan Hasil 15 pada form. Bobot tugas 24+16 dan indikator Hasil 36+24. FO/AM/Korwil mengonversi setiap divisi menjadi maksimal 25 poin; Staff/Kadiv memakai divisi sendiri. Implementasi ini tidak mengubah rumus perhitungan KPI.

## Membangun ulang PDF

Gunakan PHP yang sesuai `composer.lock` (lingkungan pengembangan ini memakai PHP 8.4). Dompdf sudah menjadi dependency aplikasi. Tidak ada browser atau Python yang diperlukan pada server untuk mengunduh atau memperbarui PDF melalui UI.

```powershell
# Gambar yang sudah disimpan digunakan kembali.
php artisan guide-modules:build
php artisan guide-modules:build --role=fo --module-version=1.3
php artisan guide-modules:build --role=am --role=korwil --role=direktur
php artisan guide-modules:build --role=staff --role=superadmin
```

Perintah menghasilkan PDF serta HTML pratinjau mandiri; HTML diabaikan Git. Periksa hasilnya sebelum diterbitkan. Opsi `--module-version` dipakai karena `--version` merupakan opsi bawaan Artisan.

Jika tampilan aplikasi berubah, perbarui gambar dengan langkah berikut. Generator fixture memakai SQLite `:memory:` serta nama/angka sintetis, bukan database atau data pengguna sebenarnya. Chrome hanya diperlukan pada mesin pembuat gambar. Jangan menyajikan fixture HTML pada web server publik.

```powershell
npm.cmd run build
php docs/modul-pengguna/capture-fixtures.php
node docs/modul-pengguna/capture-browser.mjs
node docs/modul-pengguna/capture-browser.mjs --roles
php artisan guide-modules:build
```

Script browser memakai Chrome Windows di `C:/Program Files/Google/Chrome/Application/chrome.exe`; sesuaikan path jika mesin berbeda. Screenshot menangkap panel Blade asli; nomor langkah ditambahkan saat pengambilan gambar. Periksa gambar sebelum membangun PDF. Jangan mengunggah data pribadi ke fixture.

Jalankan `node docs/modul-pengguna/capture-browser.mjs --library` untuk mengecek kartu unduhan dan formulir pengelolaan pada lebar ponsel. Hasilnya disimpan di folder pengujian, bukan sebagai gambar isi modul.

Pemeriksaan PDF opsional di mesin pengembangan:

```powershell
python -m pip install --target storage/framework/testing/pdf-tools pypdfium2 pypdf
python docs/modul-pengguna/verify-pdfs.py --version=1.3
python docs/modul-pengguna/verify-pdfs.py --role=am --role=korwil --role=direktur
python docs/modul-pengguna/verify-pdfs.py --role=staff --role=superadmin
```

Memerlukan Pillow pada Python. Hasil pemeriksaan dan lembar pratinjau tersimpan di `storage/framework/testing/module-pdf-review/`. Pemeriksaan mencakup A4, tautan, halaman kosong, serta teks melewati margin; tetap tinjau gambar dan isi PDF secara visual.

## Pemasangan dan publikasi awal

Sebelum menjalankan migrasi, gunakan prosedur backup database seperti biasa. Untuk memasang hanya fitur ini tanpa menjalankan migrasi fitur lain yang masih tertunda:

```powershell
php artisan migrate --path=database/migrations/2026_11_15_000001_create_guide_modules_table.php --force
php artisan guide-modules:build --module-version=1.3 --publish
```

Tanpa `--role`, perintah membangun/menerbitkan semua modul yang sumbernya tersedia. Untuk melengkapi AM/Korwil/Direktur tanpa mengganti PDF FO/Kadiv yang sudah direview:

```powershell
php artisan guide-modules:build --role=am --role=korwil --role=direktur --module-version=1.3 --publish
```

Perintah publikasi memakai layanan penggantian yang sama dengan UI. Pengunggah awal tercatat **Sistem**; unggahan UI mencatat akun Superadmin. Di server, PDF hasil pemeriksaan juga bisa diterbitkan lewat UI tanpa menjalankan generator. Pastikan batas PHP `upload_max_filesize`, `post_max_size`, dan batas request web server cukup untuk PDF 20 MB beserta overhead formulir.

Untuk menerbitkan hanya modul Staff/Superadmin tanpa membangun atau mengganti lima modul yang sudah diperiksa:

```powershell
php artisan guide-modules:build --role=staff --role=superadmin --module-version=1.3 --publish
```

Kedua slot sudah tersedia pada migrasi perpustakaan modul; tidak memerlukan migrasi tambahan. Alur penyiapan akun dan pengelolaan PDF juga tersedia pada sumber panduan daring; regenerasi Markdown harus tetap sesuai `SystemGuide::markdown()`.

## Cakupan modul tambahan

- **AM:** penilaian Tugas KPI FO, tugas FO yang diisi atasan, cek/tolak langsung Laporan FO, tugas dan laporan pribadi, serta pemantauan KPI. Penerimaan Tugas KPI final; pemeriksaan Laporan FO diteruskan ke Korwil.
- **Korwil:** penilaian Tugas KPI AM, pengisian tugas AM oleh atasan, keputusan akhir Laporan FO, pekerjaan pribadi, serta pemantauan wilayah. Manager dengan tambahan Korwil mengikuti jalur Korwil, bukan penilai tugas FO.
- **Direktur:** komposisi Kadiv, pemberian tugas Kadiv/Korwil, template/target Hasil per orang Kadiv, penerimaan tugas, kalender, serta rekonsiliasi. Contoh metode Hasil yang tidak tersedia pada jalur Direktur tidak disajikan sebagai langkah yang dapat dilakukan. Tiga role Direktur berbagi satu PDF; Ketua tetap modul terpisah.
- **Staff:** Tugas Saya dan penerimaan Kadiv, laporan harian serta lampiran pribadi, KPI divisi sendiri tanpa dibagi empat, pemantauan sesuai akses, Tugas Tambahan, dan membaca rekonsiliasi Data Resmi. Tidak diarahkan membuat tugas, mengatur KPI, atau mengunggah Data Resmi.
- **Superadmin:** penyiapan akun/role/divisi/cabang, kalender, komposisi, Tugas & Hasil, impor, pemeriksaan laporan, koreksi beralasan dan audit, finalisasi/buka final, pemulihan tugas, lampiran, serta pengelolaan PDF. Tidak mencakup presensi/payroll atau deploy server.

Contoh kalender memakai tanggal 15 sebagai persiapan dan tanggal 16 sebagai kewajiban pertama. Pada tanggal 16, tugas diterima dan tercapai atau kepatuhan laporan yang terisi dapat menjadi 1/1 = 100%; tanggal mendatang belum menjadi pembagi. Hari ini sudah dihitung, dan periode tugas tetap membatasi Tugas Harian.

Finalisasi hanya untuk bulan yang sudah lewat dan lengkap. Finalkan/Buka final berlaku untuk seluruh role KPI pada bulan tersebut, bukan hanya role pada filter. Pemeriksaan koreksi dan finalisasi dijalankan memakai fixture SQLite, bukan data penilaian pengguna sebenarnya.

Modul mengikuti alur saat ini, termasuk perbedaan koreksi Tugas KPI dengan perbaikan Laporan FO dalam 72 jam sejak penolakan. Penyelesaian modul tidak mengubah izin maupun perhitungan KPI.

## Backup dan pemulihan

Cadangkan **bersama-sama** tabel `guide_modules` dalam database dan seluruh `storage/app/private/guide-modules/`. Metadata saja tidak cukup. Berkas privat tidak termasuk `public/storage`; jangan memindahkannya ke disk publik. Saat memulihkan, kembalikan file dan metadata pada keadaan backup yang sama, lalu uji unduhan sebagai FO/Kadiv dan akun yang tidak berwenang.

Penggantian tidak mengarsipkan PDF lama. Simpan PDF terdahulu di backup jika dibutuhkan. File keluaran dan sumber dalam repository adalah salinan penyuntingan; salinan aktif setelah unggahan Superadmin berada di penyimpanan privat, bukan otomatis ditulis balik ke repository. Jika pembaruan dokumen dilakukan di luar aplikasi, simpan sumber revisinya agar regenerasi selanjutnya tidak menimpa isi yang lebih baru.


## Perubahan versi 1.1

Form pembuatan tugas memakai Bulan KPI. Sekali hanya meminta Tanggal Tugas; backend menyimpan mulai=selesai pada tanggal tersebut. Harian/Kumulatif tetap memakai rentang, seluruhnya dalam bulan terpilih. Mengganti bulan mengosongkan tanggal yang tidak sesuai. Salin tugas tidak menyalin jadwal lama.

Tugas Saya menampilkan Perlu Dikerjakan, Akan Datang, dan Riwayat Tugas. Laporan langsung masuk riwayat sebelum periode berakhir; Harian dikelompokkan per tugas dengan Detail Harian, jumlah status, alasan, dan lampiran. Terlewat hanya untuk jadwal lampau tanpa laporan. Pilihan bulan mengubah riwayat dan Tugas Tambahan; tugas aktif/mendatang selalu mengikuti tanggal sekarang. Tugas diisi atasan serta penugasan dibekukan tidak menawarkan pengisian kepada pemilik.

Semua tujuh PDF diperbarui menjadi versi 1.1. Tidak ada migrasi atau seeder baru untuk perubahan tanggal/papan tugas ini. Data tugas lama, form edit beserta pengunciannya, rumus KPI, dan kebijakan keputusan tetap dipertahankan.

Pemeriksaan browser untuk perubahan ini: `node docs/modul-pengguna/capture-browser.mjs --roles --verify-tasks` (setelah build dan fixture). Data contoh tambahan berada di `capture-task-board-fixtures.php`; pemeriksaan form/papan berada di `task-browser-checks.mjs`.


## Perubahan versi 1.2: penyelarasan visual

Modul Tugas & KPI memakai tema terang, teal, dan warna status yang konsisten. Tampilan diperbarui pada Tugas Saya, form dan penilaian tugas, bobot/komposisi, KPI Hasil, target/nilai, pemantauan/rekonsiliasi, kalender, serta panduan. Sidebar dan modal bersama mendapat perapian visual. Perhitungan, hak akses, nama input, payload, jadwal, dan keputusan tetap mengikuti versi 1.1.

Gambar contoh dan tujuh PDF diperbarui menjadi v1.2. Versi terdahulu dalam output tetap menjadi salinan penyuntingan; aplikasi mengunduh satu versi aktif per role melalui penyimpanan privat.

Pemeriksaan responsif: `node docs/modul-pengguna/capture-browser.mjs --visual-review`. Pemeriksaan mencakup 14 contoh halaman dan empat shell role, masing-masing pada 360/390/768/1280/1440 px. Memeriksa overflow, ukuran kontrol, drawer, dan kestabilan nama input selama interaksi. Hasil gambar tersimpan di folder testing yang diabaikan Git. `--verify-tasks` juga menguji modal pada tinggi viewport 480 px untuk simulasi ruang layar yang berkurang saat mengetik.

Tema berada di `resources/css/kpi-ui.css` dan diaktifkan lewat slot `visualTheme` pada halaman terkait. Komponen presentasional berada di `resources/views/components/kpi/`. Tidak ada migrasi atau seeder tambahan.


## Perubahan versi 1.3: pekerjaan, riwayat, dan penilaian

Tugas Saya berfokus pada pekerjaan aktif/mendatang. Tugas Tambahan beserta riwayat dan pengelolaannya tetap di halaman ini; navigasi bulan hanya berlaku untuk Tugas Tambahan. Tautan Lihat Riwayat Tugas membuka KPI Saya.

KPI Saya memiliki Ringkasan KPI dan Riwayat Tugas. Pemilihan bulan berlaku untuk kedua tab. Riwayat mendukung pencarian judul, filter keputusan, detail harian, alasan, lampiran, dan koreksi sesuai izin. Nilai komposisi berasal dari layanan yang sama; periode final mengikuti snapshot, termasuk bila rincian snapshot lama belum tersedia. Tidak ada migrasi, seeder, atau perubahan rumus penilaian.

Screenshot tugas dan riwayat FO/AM/Korwil/Staff serta ringkasan KPI diperbarui. Ketujuh modul diterbitkan sebagai v1.3 setelah pemeriksaan; publikasi lokal tidak berarti deployment ke server.

## Pemeriksaan editor Hasil dan status template

Pembaruan tugas proporsional, koreksi penilai, detail tugas, pemantauan pembuat, dan filter laporan diperiksa dengan `node docs/modul-pengguna/capture-browser.mjs --verify-management --visual-review`. Fixture serta hasil gambar tetap terpisah dari data nyata dan PDF aktif. Catatan migrasi dan penerapan ada di [kpi-tugas-proporsional-deploy.md](../kpi-tugas-proporsional-deploy.md).

Arsip/pulihkan katalog dan pengaman status aktif diperiksa dengan `node docs/modul-pengguna/capture-browser.mjs --verify-catalog --visual-review` pada mobile/desktop. Metadata urutan pilihan turut diperiksa oleh `--verify-templates`. Catatan migrasi tambahan katalog tersedia di [kpi-katalog-deploy.md](../kpi-katalog-deploy.md); PDF aktif tidak diganti otomatis.

`node docs/modul-pengguna/capture-browser.mjs --verify-templates --visual-review` menguji editor Blade asli pada mobile dan desktop dengan indikator aktif terkunci, draf, dan indikator yang belum digunakan. Setelah build dan regenerasi fixture, pemeriksaan memastikan total bobot berubah saat input diubah, indikator yang tidak digunakan tidak ikut dihitung, dan perubahan yang belum disimpan menahan aktivasi. Fixture juga memuat form Tambah Indikator Direktur dengan divisi mengikuti Kadiv. Semua data sintetis; hasil gambar berada di folder testing yang diabaikan Git. Perintah ini tidak mengunggah data atau mengganti PDF aktif.

## Pembagian bobot dan Status Hari Ini

Pemeriksaan tambahan: `node docs/modul-pengguna/capture-browser.mjs --verify-weight-board --visual-review`, setelah build dan regenerasi fixture. Memeriksa payload kelompok, respons pratinjau terlambat, perubahan pilihan penerima, tampilan 205 FO dalam satu kelompok, urutan bagian mobile, status laporan, serta tautan pengingat ke bulan KPI. Seluruhnya data sintetis lokal; PDF aktif tetap utuh. Alur dan batas perubahan dijelaskan di [pembagian-bobot-status-harian.md](../pembagian-bobot-status-harian.md).
