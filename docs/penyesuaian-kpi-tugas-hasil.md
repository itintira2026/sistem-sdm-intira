# KPI Tugas dan Hasil — Flow B dengan koreksi proporsi

## Akses Komposisi KPI

Pilihan jabatan dan orang mengikuti izin yang sama dengan penyimpanan: Ketua/Direktur mengatur Kadiv, Kadiv mengatur FO/AM/Korwil serta Staff divisinya, dan Superadmin dapat mengatur semua pilihan yang didukung. Role tambahan yang sah tetap diperhitungkan. Orang harus aktif dan sesuai jabatan efektifnya; manager dengan Korwil tidak dicampur sebagai AM. Jika jabatan diganti, pilihan orang sebelumnya dikosongkan dan filter dimuat ulang. Halaman menampilkan keterangan jika belum ada penerima yang memenuhi syarat.

## Pengaturan Kadiv

1. Buka **Komposisi Tugas & Hasil**, pilih bulan dan FO/AM/Korwil. Staff diatur per orang dalam divisinya sendiri.
2. Isi porsi Tugas. Porsi Hasil otomatis `100 - porsi Tugas`.
3. Buat tugas dalam divisi sendiri, tentukan pengisi, aturan lampiran dan bobot asli. Filter penerima lalu pilih massal. Bobot diterapkan sekaligus.
4. Pada template **KPI Hasil**, isi bobot asli item sampai totalnya sama dengan porsi Hasil, simpan dan aktifkan.
5. Periksa rekonsiliasi gabungan. Empat divisi harus lengkap untuk FO/AM/Korwil. Staff dan Kadiv memakai divisi sendiri.

Contoh Finance: Tugas 10, Hasil 90. Satu tugas berbobot 10, tiga indikator Hasil berbobot 45, 27 dan 18. Jangan memasukkan bobot konversi fitur secara manual.

### Bobot personal oleh Kadiv

Buka **KPI Tugas → Tugas & Bobot Personal**, pilih orang melalui **Atur Bobot Personal**. Kadiv hanya melihat dan mengubah tugas dari divisinya; Superadmin dapat mengatur semua divisi. Pilih bulan lalu bagi ulang bobot dan target orang tersebut. Total bobot setiap divisi harus tetap sesuai porsi Tugas: misalnya dua tugas Finance 6%+4% dapat menjadi 8%+2% untuk satu FO. Bobot FO lain dan default tugas tidak berubah. Untuk periode lama tanpa komposisi, total lama 100% tetap dipertahankan dengan menghitung bobot divisi lain yang tidak sedang diedit.

Perubahan default tugas berikutnya hanya diterapkan kepada penerima aktif yang masih memakai nilai default lama; bobot personal yang berbeda dipertahankan.

## Rumus

Skor Tugas/Hasil per divisi dinormalisasi dalam keranjangnya. Untuk `n` divisi, `r[d]` adalah rasio Tugas, `t[d]` skor Tugas, `h[d]` skor Hasil (semua 0..1):

```
Wtask = sum(r[d]) / n
Wresult = 1 - Wtask
TaskBasket = sum((t[d] / n) * (r[d] / Wtask))
ResultBasket = sum(h[d] * (1-r[d]) / (n * Wresult))
Total = TaskBasket * Wtask + ResultBasket * Wresult
Flow A = sum(r[d]*t[d] + (1-r[d])*h[d]) / n
```

Keranjang dengan porsi nol dilewati. `n=4` untuk FO/AM/Korwil; `n=1` untuk Staff/Kadiv. Tidak ada pembagian empat tambahan. Tidak ada pembulatan antara agregasi dan penggabungan. Angka JSON komposisi mempertahankan presisi; tampilan total dibulatkan tiga desimal.

Contoh dokumen menghasilkan Tugas 97%, Hasil 91,333333…%, total 92,750%, sama dengan Flow A. Perbandingan mesin float diuji dengan toleransi `1e-12` untuk representasi biner.

## Pengisian dan keputusan

- Pengisian sendiri: kirim capaian/bukti, menunggu penilai. Klaim checklist tidak menentukan nilai; keputusan penilai yang menentukan.
- Pengisian atasan: atasan menetapkan Ya/Diterima atau Tidak/Tidak diterima, lalu **Submit Penilaian**. Nilai tetap milik bawahan. Tugas pribadi atasan dikirim terpisah.
- Pada **Isi Penilaian Bawahan**, atasan memilih keputusan langsung per baris, dapat mencari FO/tugas, memfilter cabang, atau memakai **Terima yang tampil**. Satu submit menyimpan hingga 100 penilaian. Baris yang tidak dipilih tetap menunggu. Alasan penolakan, angka capaian dan lampiran sesuai aturan diisi pada baris yang sama. Jika ada isian tidak valid atau tidak berwenang, seluruh batch dibatalkan, termasuk file baru.
- FO dinilai AM (manager tanpa Korwil). AM dinilai Korwil. Korwil dinilai Kadiv yang divisinya sama dengan divisi tugas, atau Ketua/Direktur. Staff oleh Kadiv satu divisi dengan Staff dan tugasnya; Kadiv oleh Ketua/Direktur. Tidak boleh menilai diri sendiri.
- Pembatasan Kadiv berlaku pada antrean, pengisian oleh atasan, keputusan massal, dan permintaan langsung. Divisi kosong tidak dianggap cocok. Superadmin serta kewenangan sah role tambahan tetap mengikuti aturan masing-masing. Hak pemantauan dan hak melihat sebagai penerima/pembuat tidak dirombak; keputusan lama tidak ditulis ulang.
- Keputusan hanya Diterima/Tidak diterima. Tidak diterima wajib alasan dan tidak membuka revisi.
- Pengisian/koreksi hanya pada tanggal tugas, atau hari pengiriman yang sama untuk entry tunggal, sebelum keputusan. Keputusan atasan tidak dibatasi tanggal.
- Tugas angka diterima tetap mengikuti target dan mode sekali/harian/kumulatif. Tugas checklist diterima berarti tercapai.
- Semua jenis lampiran diterima hingga 100 MB per file (juga tunduk pada batas upload PHP/server). File baru disimpan privat dan diunduh melalui pemeriksaan akses.

## Kompatibilitas dan data belum lengkap

- Migrasi hanya menambahkan tabel/kolom; tidak menghapus data maupun mengubah keputusan lama.
- Bulan/subjek tanpa komposisi tetap memakai perhitungan lama. Setelah komposisi disimpan, bobot lama harus diselaraskan secara eksplisit; tidak dikonversi diam-diam.
- Status lama `checked` diperlakukan sebagai menunggu keputusan final oleh penilai baru. Tidak ada aksi baru yang menghasilkan `checked`.
- Data Hasil kosong/tidak dapat dinilai, komposisi divisi kurang, bobot tidak sesuai, atau isian tugas yang menunggu keputusan membuat total gabungan **belum lengkap**. Tidak ada redistribusi bobot untuk menyembunyikan kekurangan tersebut.
- Hari kerja berlalu tanpa isian tetap tidak tercapai, mengikuti kalender kerja yang sudah ada.
- Snapshot final lama tetap dibaca sebagaimana tersimpan. Bulan dengan total gabungan belum lengkap tidak bisa difinalkan.
- Perubahan pada bulan final memerlukan **Buka Final**. Koreksi keputusan final per entry memakai fitur koreksi Superadmin yang sudah ada, dengan alasan dan audit trail.
- Korwil tidak lagi membuat tugas baru; tugas lama dan riwayatnya tetap ada. Ketua/Direktur dan Superadmin mempertahankan kewenangan penugasan yang sudah ada.

## Validasi

Jalankan `php vendor/bin/pest --testsuite=Unit`, `php artisan view:cache`, dan `npm.cmd run build` pada Windows. Test integrasi menggunakan SQLite `:memory:` dengan migrasi subsistem, bukan database lokal.


## Jadwal baru dan Tugas Saya (15 November 2026)

- Saat membuat tugas: pilih Bulan KPI. Sekali memakai satu Tanggal Tugas dan disimpan sebagai periode satu hari. Harian/Kumulatif memakai mulai sampai selesai dalam bulan yang sama, paling lambat akhir bulan. Backend menolak tanggal lintas bulan; periode palsu pada request Sekali diabaikan.
- Jadwal masa depan langsung terlihat pada Akan Datang tanpa tombol isi. Perlu Dikerjakan berisi isian saat ini yang belum dilaporkan, termasuk keterangan menunggu atasan.
- Riwayat Tugas menampilkan laporan segera setelah dikirim, keputusan, alasan/lampiran, serta jadwal lampau tanpa laporan (Terlewat). Harian diringkas per tugas dengan Detail Harian; satu tugas dapat mempunyai isian hari ini dan riwayat sebelumnya.
- Riwayat mengikuti bulan tanggal akhir seperti sebelumnya, termasuk data lama lintas bulan. Navigasi bulan hanya memengaruhi riwayat dan Tugas Tambahan. Riwayat tetap 8 tugas/halaman, Tugas Tambahan 5/halaman.
- Koreksi biasa tetap mengikuti TaskEntryPolicy: hari pengisian yang sama sebelum keputusan; keputusan atasan dapat kemudian selama memenuhi aturan aktif/final. Penugasan beku/nonaktif hanya dibaca. Rumus perhitungan, form edit, dan data lama tidak diubah.
- Panduan daring, Markdown, gambar, dan tujuh PDF diperbarui ke versi 1.1. Tidak memerlukan migrasi/seeder tambahan.
