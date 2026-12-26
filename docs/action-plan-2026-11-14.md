# Rekap Pekerjaan Mingguan dan Action Plan

Diperbarui: 14 November 2026.

## Pekerjaan yang sudah dilakukan

- [x] Diskusi dan evaluasi bersama Kadiv Finance, HR, dan Operasional untuk menguji kesesuaian sistem dengan isian serta kebutuhan KPI masing-masing divisi.
- [x] Pengerjaan penyesuaian sistem berdasarkan hasil evaluasi dan masukan dari diskusi bersama Kadiv, terutama pengaturan bobot, penugasan, pengisian, dan penilaian KPI.
- [x] Perbaikan kesalahan perhitungan persentase pembagian bobot per divisi. Menyelaraskan perhitungan dua kelompok KPI Tugas dan KPI Hasil dengan perhitungan acuan (Flow A) melalui koreksi proporsi Flow B bagian kedua.
- [x] Simulasi dan pengujian kesesuaian nilai: contoh acuan menghasilkan 92,750% pada kedua metode. Menguji variasi rasio, penilaian empat divisi untuk FO/AM/Korwil, dan penilaian divisi sendiri untuk Staff, termasuk penanganan rasio nol serta data belum lengkap.
- [x] Pengembangan dan penyelarasan komposisi KPI bulanan, template per role/per orang, target dan nilai melalui impor Excel, serta pengaturan bobot asli Tugas dan Hasil.
- [x] Penyederhanaan pembuatan dan distribusi tugas: divisi wajib, filter penerima berdasarkan role/cabang, penugasan massal, bobot default, serta pengaturan bobot dan target personal oleh Kadiv sesuai divisinya.
- [x] Penyesuaian cara pengisian tugas: dapat diisi penerima sendiri atau atasan, mendukung checklist/angka dan lampiran, serta memastikan nilai tetap tersimpan atas nama orang yang dinilai.
- [x] Penyederhanaan alur penilaian menjadi Diterima/Tidak diterima, keputusan langsung oleh AM untuk FO, penilaian beberapa tugas sekaligus dalam satu halaman, serta aturan koreksi sebelum keputusan pada hari yang sama.
- [x] Penyelarasan hak akses dan pengelompokan role: AM adalah manager tanpa role Korwil, sedangkan manager dengan role tambahan Korwil dikelompokkan sebagai Korwil agar tidak dihitung ganda.
- [x] Penyempurnaan rekonsiliasi dan rincian capaian tugas, ringkasan Tugas/Hasil, ekspor hasil, serta penyimpanan hasil final untuk menjaga riwayat penilaian.
- [x] Penyempurnaan tampilan dan navigasi sidebar agar KPI Tugas dan KPI Hasil lebih jelas, serta pengembangan pencarian langsung pada beberapa halaman sistem.
- [x] Penyempurnaan pengaturan/edit tugas: pengaturan inti dapat diubah sebelum ada isian, kemudian dikunci setelah laporan atau penilaian tersedia agar data yang sudah masuk tetap terjaga.
- [x] Penyusunan dokumentasi perubahan dan langkah pengaturan KPI sebagai acuan penggunaan serta pengembangan berikutnya.

## Pengujian dan verifikasi yang sudah dilakukan

- Pengujian otomatis perhitungan KPI dan pembagian bobot, termasuk perbandingan terhadap Flow A tanpa pembulatan di tengah perhitungan.
- Pengujian alur pengisian sendiri/atasan, keputusan diterima/tidak diterima, batas koreksi, lampiran, dan penyimpanan nilai milik penerima tugas.
- Pengujian penugasan massal dan bobot personal agar perubahan tidak memengaruhi penerima atau divisi lain.
- Pengujian penilaian massal: baris yang belum dipilih tetap menunggu; kesalahan pada satu baris membatalkan penyimpanan batch beserta file baru.
- Pengujian akses berdasarkan role dan cabang, serta kompatibilitas keputusan dan hasil final lama.
- Verifikasi kompilasi tampilan dan build frontend.
- Penambahan skenario pengujian untuk edit/penguncian tugas, petunjuk bobot saat pembuatan tugas, rincian capaian, dan pencarian langsung.

Catatan: pengujian pengembangan di atas terpisah dari pengujian lanjutan bersama pengguna dan proses deploy yang masih tercantum dalam action plan.

## Action plan berikutnya

- [ ] Testing memberikan tugas kepada Kadiv.
- [x] Redesign tampilan dan penjelasan pengaturan KPI Hasil agar lebih mudah dipahami pengguna, termasuk penamaan file template unduhan.
- [x] Redesign Panduan Sistem menjadi pilihan kebutuhan dan satu alur kerja per role, termasuk kondisi pengisian/penilaian, penyebab nilai 0, serta contoh setting Kadiv dari persiapan sampai hasil; penjelasan rinci tersedia sebagai bacaan tambahan.
- [ ] Membuat panduan dalam format Word (.docx) atau PDF agar dapat dibagikan per role.
- [ ] Deploy pembaruan ke server.
- [ ] Memberikan penjelasan langsung kepada end user dari berbagai role mengenai alur penggunaan dan pengaturan sistem.

## Dasar pencatatan

Rekap disusun dari aktivitas yang disampaikan pengguna, diskusi penyesuaian KPI, riwayat commit, perubahan kode lokal, dokumentasi, serta skenario dan hasil pengujian yang tercatat selama pengerjaan. Tanggal commit tidak digunakan untuk menentukan tanggal pelaksanaan setiap kegiatan karena satu commit dapat memuat pekerjaan beberapa hari.
