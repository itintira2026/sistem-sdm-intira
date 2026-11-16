# Arsip katalog dan urutan indikator KPI

Pembaruan ini memerlukan satu migrasi tambahan, tanpa seeder. Jalankan dengan PHP yang sesuai aplikasi setelah memeriksa migrasi yang sudah terpasang:

```sh
php artisan migrate:status
php artisan migrate --path=database/migrations/2026_11_17_000001_add_catalog_archive_and_template_selection_priority.php --force
npm ci
npm run build
php artisan optimize:clear
```

Perintah migrasi di atas hanya untuk tambahan katalog pada basis data yang sudah memiliki migrasi sebelumnya. Untuk server yang tertinggal, selesaikan migrasi sebelumnya sesuai urutan tanggal terlebih dahulu. Dua kolom baru bersifat nullable: `report_fields.archived_at` dan `report_template_items.selection_priority`. Migrasi tidak mengarsipkan data, mengubah bobot, atau mengisi urutan otomatis pada baris lama.

Kadiv dapat mengarsipkan/memulihkan master milik divisinya; Superadmin mengikuti akses master yang sudah ada. Direktur tetap menambah indikator melalui template Kadiv, dan menghubungi Superadmin untuk perubahan master. Indikator arsip tetap aktif untuk template yang sudah memakainya, termasuk unggahan dan perhitungan. Salin bulan lalu melewati indikator arsip dan item yang tidak memiliki pembanding; bobot perlu diperiksa kembali sebelum aktivasi.

Urutan tampilan tersimpan per subjek template dan bulan. Indikator KPI tampil lebih dahulu, lalu pendukung, lalu yang belum digunakan. Centang baru naik setelah simpan draf berhasil; perubahan bobot/metode dan aktivasi tidak menaikkan urutan. Rumus penilaian, histori tugas, dan menu FO/AM mengikuti alur sebelumnya.

Panduan daring dan sumber Markdown sudah diperbarui. PDF yang sudah diterbitkan tidak diganti otomatis oleh pembaruan ini.
