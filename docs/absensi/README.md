# Frontend absensi

Halaman `/absensi` memakai satu form, satu elemen video, dan proses backend yang sudah ada. Kamera dan tindakan absensi berada di luar area informasi yang digulir. Riwayat hari ini, outfit, serta closing tersedia melalui panel tanpa membuat ulang input file.

## Tampilan

- Desktop dua kolom, diuji tanpa scroll halaman utama pada 1280×720, 1366×768, dan 1440×900 (zoom 100%).
- HP portrait menempatkan kamera di atas dan tindakan di bawah; informasi/detail berada dalam area gulir di tengah. Landscape pendek memakai dua kolom.
- Foto JPEG dari fungsi capture yang sama ditampilkan selama pengiriman. Tidak ada foto tambahan, konfirmasi pengiriman baru, atau penyimpanan foto di browser.
- Menutup panel tidak menghapus pilihan file atau mengubah toggle closing. Input tetap dimiliki `attendanceForm`; toggle closing tetap menentukan apakah kategori/file ikut dikirim.
- Mobile dan desktop hanya merender tindakan yang tersedia menurut status hari ini. Satu tombol memakai lebar penuh dan dua tombol berbagi satu baris. Setelah Check Out, area tindakan menampilkan "Absensi hari ini selesai". Tombol tetap terlihat saat dinonaktifkan sementara selama pengiriman. Check Out langsung setelah Check In tetap diperbolehkan tanpa istirahat.
- Check Out memakai satu dialog ketik `PULANG` setelah pemeriksaan kamera, wajah, dan kategori closing. Huruf besar/kecil serta spasi tepi diabaikan. Kembali, Escape, dan klik latar membatalkan; Enter hanya melanjutkan jika kata sesuai. Isian direset pada setiap pembukaan dan tidak ikut payload atau disimpan. Dialog berada di luar form, memakai fokus bawaan `<dialog>`, dan dapat digulir pada layar pendek.

CSS khusus berada di `resources/css/attendance.css`; interaksi panel dan preview di `resources/js/attendance-ui.js`. Fungsi kamera, verifikasi, GPS, capture, dan submit dipertahankan pada partial skrip halaman.

## Kontrak dan penanganan gagal

Route/method/enctype, CSRF, nama field, empat nilai status, aturan tombol dari Blade, radius, verifikasi wajah beserta fallback, ukuran JPEG, dan watermark dipertahankan. Tidak memerlukan migrasi/seeder.

Perbaikan error decoder kamera: sebelum submit, video harus memiliki frame dengan lebar/tinggi positif dan JPEG hasil canvas harus berhasil dibaca browser. Server membaca byte gambar menggunakan `BinaryImageDecoder`; base64 yang kosong atau berisi gambar rusak mengembalikan pesan untuk mengambil foto ulang. Konversi selfie diselesaikan sebelum folder/file/data absensi ditulis. Aturan bisnis absensi tidak berubah.

Perapian frontend terkait:

- Koordinat ditunggu sebelum capture, agar watermark tidak berisi `NaN` saat GPS awal belum selesai. Resolusi tetap 480 piksel dan encoding JPEG tetap 0,8.
- Selama pengiriman, semua tindakan dinonaktifkan. Jika gagal, status disabled masing-masing tombol dipulihkan ke keadaan sebelum pengiriman.
- Kategori closing yang kosong membuka panel sebelum kolom difokuskan. Daftar upload dapat bergulir tanpa batas tinggi konten 1000 piksel sebelumnya.
- Keterangan outfit mengikuti batas server yang sudah ada, yaitu 5 MB; closing tetap 2 MB.

## Pemeriksaan pengembangan

Gunakan PHP yang sesuai dependency proyek; lingkungan ini memakai PHP 8.4.

```powershell
npm.cmd run build
php docs/absensi/capture-fixtures.php
node docs/absensi/verify-browser.mjs
php docs/absensi/verify-images.php
php artisan test --compact --filter=AttendanceViewTest
php artisan test --compact --filter=AttendanceSubmissionTest
```

Fixture memakai model contoh yang tidak disimpan dan koneksi SQLite `:memory:`. Tidak membaca data absensi asli. HTML dan gambar pemeriksaan tersimpan pada `storage/framework/testing/attendance-fixtures` dan `attendance-review`, yang diabaikan Git. Jangan menyajikan fixture pada server publik.

Script browser memakai Chrome lokal dengan perangkat kamera sintetis, GPS dan detektor wajah simulasi. Pengiriman form dicegat sebelum jaringan; tidak mengakses kamera asli dan tidak membuat absensi. Mencakup viewport desktop/HP/landscape, seluruh keadaan tombol, file yang bertahan saat panel ditutup, pasangan kategori/file, pembatalan Check Out, klik berulang, koordinat watermark, dan kegagalan kamera/model/GPS/capture. Simulasi menguji integrasi UI, bukan akurasi deteksi wajah atau perangkat GPS asli.

`verify-images.php` benar-benar mengonversi JPEG dari tujuh viewport browser melalui Intervention/GD menjadi WebP. `AttendanceSubmissionTest` mengirim foto kamera sintetis melalui route POST dan middleware Laravel, lalu memeriksa penyimpanan WebP, outfit/closing, empat aksi, radius, duplikasi, serta foto rusak dan percobaan ulang. Database pengujian SQLite di memori dan storage palsu terpisah dari data pengguna. Fixture `tests/Fixtures/attendance-camera.jpg` berasal dari perangkat kamera sintetis Chrome, tanpa foto pengguna.

Pemeriksaan browser juga membuka dialog Check Out yang sebenarnya, menguji variasi kata, fokus/Enter/Escape, pembatalan, file yang tetap dipilih, klik berulang, serta konfirmasi ulang setelah kegagalan GPS/capture. Viewport pendek menyimulasikan ruang layar yang berkurang; keyboard fisik HP tetap perlu diperiksa pada perangkat.

Pemeriksaan ini belum membuktikan penyebab kerusakan pada foto asli dari perangkat yang melaporkan error. Log memastikan kegagalan terjadi saat decode selfie. Pengujian browser sebelumnya hanya mencegat submit, sehingga belum menguji jalur decoder server; pengujian POST di atas menutup celah tersebut.

Daftar uji coba pemakaian pengguna tetap disiapkan terpisah sesuai jadwal pengguna.
