<?php

// Action-first journeys. The kpi.php catalog supplies optional explanations and tested examples.
$step = fn ($title, $action, $menu = null, $conditions = [], $settings = [], $branches = [], $table = null) => compact('title', 'action', 'menu', 'conditions', 'settings', 'branches', 'table');
$problem = fn ($condition, $action) => compact('condition', 'action');
$ref = fn ($topic, $blocks = null) => compact('topic', 'blocks');
$flow = fn ($title, $summary, $group, $before, $steps, $outcomes, $problems = [], $references = [], $next = []) => compact('title', 'summary', 'group', 'before', 'steps', 'outcomes', 'problems', 'references', 'next');

$taskProblems = [
    $problem('Tugas tidak muncul', 'Periksa Perlu Dikerjakan dan Akan Datang di Tugas Saya; laporan tersimpan berada di KPI Saya → Riwayat Tugas (pilih bulan yang benar). Periksa penugasan penerima. Hubungi pembuat tugas jika Anda belum ditugaskan.'),
    $problem('Tombol isi/edit tidak tersedia', 'Periksa pengisi tugas, tanggal, status keputusan, dan penguncian. Tugas yang diisi atasan tidak diisi penerima.'),
    $problem('Nilai masih 0', 'Periksa apakah sudah diisi, sudah diterima, dan target tercapai. Buka alur Melihat nilai KPI untuk membedakan setiap penyebab.'),
];
$resultProblems = [
    $problem('Kolom unggahan tidak muncul', 'Pastikan indikator aktif, bulan/subjek benar, serta sumber dan metode sesuai. Unduh template baru setelah mengubah pengaturan.'),
    $problem('Hasil belum lengkap', 'Periksa komposisi, jumlah bobot, nilai, target/batas, dan data pembanding yang diwajibkan.'),
    $problem('Pengaturan terkunci', 'Indikator aktif hanya dapat dibuka kembali oleh Superadmin. Bulan final juga harus dibuka sebelum perubahan yang memengaruhi hasil.'),
];

$flows = [
    'isi-entry' => $flow('Mengisi Tugas Saya', 'Buka tugas, periksa siapa pengisinya, lalu kirim dan pantau keputusan.', 'pribadi',
        ['Periksa tanggal/periode tugas dan siapa pengisinya.', 'Siapkan bukti jika lampiran diwajibkan.'], [
            $step('Buka tugas', 'Masuk Tugas Saya. Perlu Dikerjakan menampilkan isian yang belum dikirim; Status Hari Ini menampilkan laporan hari ini beserta keputusannya (5 per halaman, dapat difilter); Akan Datang menampilkan jadwal terdekat. Buka judul untuk rincian. Pilihan bulan di halaman ini hanya mengubah Tugas Tambahan. Gunakan Lihat Riwayat Tugas untuk membuka KPI Saya.', 'isi-entry'),
            $step('Periksa pengisi dan jadwal', 'Baca pengisi, target, tanggal, dan kebutuhan lampiran.', null, [
                'Diisi penerima sendiri: lanjutkan mengisi hasil.',
                'Diisi atasan: Anda memantau hasil; atasan yang mengisi. Riwayat tetap milik Anda.',
                'Harian: isi pada hari kerja yang dijadwalkan. Sekali baru: isi hanya pada Tanggal Tugas. Kumulatif: isi selama rentang tugas. Tugas lama tetap mengikuti periode yang tersimpan.',
            ]),
            $step('Isi hasil dan kirim', 'Jika diisi sendiri, isi angka atau laporkan checklist sesuai pekerjaan; tambahkan bukti yang diminta, lalu simpan.'),
            $step('Pantau keputusan :penilai', 'Sesudah dikirim, laporan tetap terlihat di Status Hari Ini sampai hari berganti. Pengingat laporan lama yang menunggu keputusan membuka riwayat bulan KPI terkait. Seluruh laporan tersedia di KPI Saya → tab Riwayat Tugas dengan status Menunggu keputusan :penilai. Menyimpan belum berarti tugas mendapat nilai. Buka Detail Harian untuk rincian per tanggal.', null, [
                'Masih menunggu: koreksi hanya pada hari pengisian yang sama selama jadwal/periode masih memungkinkan.',
                'Diisi atasan: pengiriman atasan langsung menjadi keputusan final.',
            ]),
            $step('Periksa capaian', 'Setelah Diterima, periksa target serta mode tugas. Checklist diterima menjadi tercapai; tugas angka tetap mengikuti target.', null, [
                'Tidak diterima: baca alasan. Pengisian biasa tidak dapat dikirim ulang.',
                'Penilai belum memutuskan sampai besok: keputusan tetap dapat diberikan kemudian; waktu koreksi Anda tidak bertambah.',
                'Kesalahan setelah final: minta pemeriksaan koreksi administratif kepada pengelola.',
            ]),
        ], ['Anda dapat membedakan Belum dimulai, belum diisi, Menunggu keputusan, Diterima, Tidak diterima, dan Terlewat. Terlewat adalah jadwal lampau tanpa laporan; hari ini dan jadwal mendatang tidak termasuk.', 'Untuk melihat pengaruhnya pada nilai, lanjutkan ke Melihat nilai KPI.'], $taskProblems,
        [$ref('isi-entry', [1, 2]), $ref('setting-tugas', [1])], ['kpi-saya']),

    'penilaian-tugas' => $flow('Menilai laporan tugas :bawahan', 'Periksa laporan yang diisi bawahan, lalu berikan keputusan final.', 'penilaian',
        ['Tugas diisi penerima sendiri dan laporannya sudah dikirim.', 'Anda merupakan penilai yang berwenang; tidak menilai diri sendiri.', 'Kadiv menilai Korwil hanya untuk divisi tugasnya. Untuk Staff, divisi Kadiv, Staff, dan tugas harus sesuai.'], [
            $step('Buka antrean penilaian', 'Masuk Penilaian Tugas, lalu cari penerima atau judul tugas.', 'penilaian-tugas'),
            $step('Periksa hasil pekerjaan', 'Baca angka/checklist, target, tanggal, dan lampiran. Pastikan pekerjaan sesuai laporan.'),
            $step('Pilih keputusan', 'Pilih Terima atau Tidak terima. Alasan wajib diisi untuk Tidak terima.', null, ['Untuk keputusan massal, periksa semua baris terpilih. Baris yang tidak dipilih tetap menunggu.']),
            $step('Simpan dan periksa status', 'Keputusan langsung final. Checklist diterima menjadi tercapai; angka diterima tetap dibandingkan dengan target.'),
        ], ['Status laporan berubah sesuai keputusan. Tidak ada tahap checked baru untuk Tugas KPI.', 'Keputusan dapat diberikan pada hari berikutnya selama tugas aktif, belum final, dan bulan belum dikunci.'], [
            $problem('Laporan tidak ada di antrean', 'Periksa apakah sudah dikirim, sudah final, diisi atasan, atau di luar kewenangan/cabang/divisi Anda.'),
            $problem('Salah memberi keputusan', 'Keputusan tidak dibalik melalui pengisian biasa. Minta pemeriksaan koreksi administratif dengan alasan yang benar.'),
        ], [$ref('penilaian-tugas', [0, 2])], ['kpi-tim']),

    'isi-atasan' => $flow('Mengisi penilaian tugas :bawahan', 'Isi tugas yang ditetapkan untuk diisi atasan; pengiriman langsung final.', 'penilaian',
        ['Pengaturan tugas adalah Diisi atasan.', 'Periksa tanggal dan siapkan angka/bukti jika diperlukan.', 'Pengisian oleh Kadiv mengikuti divisi tugas; Staff juga harus satu divisi dengan Kadiv.'], [
            $step('Buka penilaian bawahan', 'Masuk Isi Penilaian Bawahan dan pilih tanggal.', 'isi-atasan'),
            $step('Pilih penerima yang diperiksa', 'Gunakan pencarian nama/tugas dan filter cabang. Periksa kembali baris yang tampil.'),
            $step('Isi hasil dan keputusan', 'Isi angka bila diminta; pilih Terima/Tidak terima. Lewati berarti belum diproses.', null, ['Alasan wajib untuk Tidak terima.', 'Unggah bukti sesuai kebijakan lampiran.', 'Gunakan Terima yang tampil hanya setelah seluruh hasil filter diperiksa.']),
            $step('Kirim penilaian', 'Periksa pilihan, lalu kirim maksimal 100 keputusan sekaligus. Pengiriman langsung final atas nama bawahan.'),
        ], ['Nilai dan riwayat melekat pada penerima tugas dengan jejak pengisi/penilai.', 'Tugas pribadi dan laporan harian Anda tetap diisi terpisah.'], [
            $problem('Pengiriman batch gagal', 'Perbaiki baris yang dijelaskan pada pesan kesalahan. Seluruh batch beserta file barunya dibatalkan, lalu kirim kembali setelah diperiksa.'),
            $problem('Tugas tidak muncul', 'Periksa tanggal, pengaturan pengisi, kewenangan, dan apakah keputusan sudah final.'),
        ], [$ref('isi-atasan', [1])], ['penilaian-tugas', 'laporan-harian']),

    'kpi-saya' => $flow('Melihat nilai KPI dan mencari penyebab 0', 'Periksa status tugas, target, hari kerja, dan bagian Hasil sebelum menyimpulkan nilai.', 'pribadi',
        ['Gunakan bulan yang sama dengan periode penilaian.'], [
            $step('Buka KPI Saya', 'Pilih bulan. Tab Ringkasan KPI menampilkan nilai total, komponen Tugas dan Hasil, serta rincian penilaian per divisi. Periode final mengikuti snapshot tersimpan.', 'kpi-saya'),
        $step('Periksa keputusan tugas', 'Buka tab Riwayat Tugas. Cari judul atau filter status; buka Detail Harian untuk tanggal laporan, keputusan, alasan, dan lampiran. Menunggu keputusan belum berarti gagal. Koreksi tersedia hanya sesuai izin pada hari yang sama. Tab Tugas Tambahan menampilkan catatan di luar KPI; pengelolaannya tetap melalui Tugas Saya.'),
            $step('Periksa target dan mode', 'Untuk angka, bandingkan hasil dengan target. Periksa apakah tugas sekali, harian, atau kumulatif.', null, [
                'Sekali: target 10, diterima 8 menghasilkan 80% bila proporsional; tanpa proporsional belum tercapai (0%).',
                'Kumulatif: target 10, diterima 8 → 80%.',
                'Harian: periksa rata-rata capaian tiap hari kerja. Metode proporsional memakai rasio per hari; tanpa proporsional tiap hari bernilai 0 atau 100%.',
            ]),
            $step('Lihat gabungan Tugas dan Hasil', 'Buka Rekonsiliasi KPI Tugas & Hasil pada bulan yang sama untuk membaca kontribusi divisi dan kelengkapan.', 'rekonsiliasi'),
        ], ['Anda mengetahui apakah angka tersebut capaian tugas, skor indikator, kontribusi bobot, atau total KPI.', 'Nilai 0 berbeda dari Belum lengkap; hasil final memakai rekaman final.'], [
            $problem('Belum diisi', 'Periksa jadwal dan siapa pengisinya. Isi jika masih tersedia; jika diisi atasan, pantau pengisian atasan.'),
            $problem('Masih menunggu keputusan', 'Tunggu keputusan penilai. Jika perlu, tindak lanjuti melalui koordinasi kerja yang berlaku.'),
            $problem('Tidak diterima', 'Baca alasan penilai. Pengisian biasa tidak dibuka ulang; kesalahan administratif diperiksa pengelola.'),
            $problem('Diterima tetapi masih 0', 'Periksa target, jenis tugas, dan hari kerja. Diterima tidak otomatis membuat semua tugas angka menjadi 100%.'),
            $problem('Belum lengkap', 'Periksa bagian/indikator yang belum tersedia pada rincian. Pengaturan atau data Hasil ditindaklanjuti pengelolanya.'),
        ], [$ref('kpi-saya', [1]), $ref('setting-tugas', [1])], ['isi-entry']),

    'laporan-fo' => $flow('Mengisi dan memperbaiki Laporan FO', 'Ikuti laporan per slot, pemeriksaan AM, dan keputusan Korwil.', 'pribadi',
        ['Periksa shift, slot, dan jendela waktu pada FO Dashboard.'], [
            $step('Buka slot laporan', 'Masuk FO Dashboard dan pilih slot yang tersedia.', 'laporan-fo'),
            $step('Isi data dan bukti', 'Isi field sesuai pekerjaan dan satuan yang diminta. Periksa kembali sebelum menyimpan.'),
            $step('Pantau pemeriksaan', 'Laporan diperiksa AM dan diputuskan Korwil; Korwil dapat memutuskan langsung sesuai kewenangan.'),
            $step('Perbaiki jika ditolak', 'Buka riwayat, baca alasan, lalu gunakan Edit jika masih tersedia.', null, ['Laporan ditolak dapat diperbaiki dalam 3 × 24 jam sejak penolakan sesuai modul Laporan FO.', 'Aturan ini berbeda dari koreksi Tugas pada hari pengisian yang sama.']),
        ], ['Laporan yang disetujui dapat menjadi sumber angka KPI Hasil jika field/template indikatornya memang digunakan.'], [
            $problem('Slot atau tombol Edit tertutup', 'Periksa waktu pengisian/status dan batas perbaikan pada riwayat.'),
            $problem('Angka belum masuk Hasil', 'Periksa keputusan final laporan, periode, aktivasi indikator, dan target/batas bersama pengelola.'),
        ], [], ['kpi-saya']),

    'validasi-fo' => $flow('Memproses Validasi FO', 'Periksa laporan slot FO sesuai kewenangan AM atau Korwil.', 'penilaian',
        ['Ini alur Laporan FO, terpisah dari Penilaian Tugas.', 'Periksa cabang serta jendela tindakan yang tersedia.'], [
            $step('Buka Validasi FO', 'Pilih tanggal/cabang dan buka laporan yang akan diperiksa.', 'validasi-fo'),
            $step('Cocokkan data dan bukti', 'Periksa angka, lampiran, dan catatan laporan sebelum memberi tindakan.'),
            $step('Lakukan tindakan sesuai peran', ':validasi_fo', null, ['Tidak semua pengguna yang dapat melihat laporan boleh memberi keputusan.', 'Jika ditolak, isi keterangan yang membantu FO memperbaiki laporan.']),
            $step('Periksa status berikutnya', 'Laporan yang ditolak dapat diperbaiki FO sesuai jendela modul, lalu diproses kembali. Laporan yang disetujui dapat menjadi sumber indikator Hasil.'),
        ], ['Anda dapat membedakan status pemeriksaan AM dan keputusan final Korwil.'], [
            $problem('Tombol tindakan tidak tersedia', 'Periksa role, cabang, status, dan batas waktu tindakan pada modul Validasi FO.'),
        ], [$ref('laporan-fo')], ['kpi-tim']),

    'laporan-harian' => $flow('Mengisi laporan harian pribadi', 'Lengkapi field harian untuk peran Anda dan periksa data yang tersimpan.', 'pribadi',
        ['Tanggal mengikuti waktu lokal yang ditampilkan pada form.', 'Field mengikuti template role/orang yang aktif.'], [
            $step('Buka laporan harian', 'Periksa tanggal dan field yang tersedia untuk Anda.', 'laporan-harian'),
            $step('Isi data sesuai satuan', 'Isi angka, Ya/Tidak, teks, atau file sesuai field. Ikuti syarat lampiran pada form.'),
            $step('Simpan dan periksa', 'Pastikan laporan tersimpan. Perbaikan mengikuti hari yang sama menurut waktu lokal pengguna.'),
            $step('Pantau hasil indikator', 'Data dapat dipakai oleh indikator Hasil sesuai penggabungannya. Pengisian tugas bawahan tidak otomatis mengisi laporan pribadi ini.'),
        ], ['Laporan harian pribadi tersimpan terpisah dari Tugas Saya dan penilaian bawahan.'], [
            $problem('Field tidak muncul', 'Periksa aktivasi, periode, dan sumber indikator bersama pengelola. Field sumber upload diisi melalui Target & Nilai.'),
        ], [$ref('laporan-harian', [1])], ['kpi-saya']),

    'tugas-tambahan' => $flow('Mencatat Tugas Tambahan', 'Simpan aktivitas pribadi di luar tugas berbobot.', 'pribadi', [], [
        $step('Buka Tugas Saya', 'Cari bagian Tugas Tambahan dan pilih Tambah.', 'tugas-tambahan'),
        $step('Isi aktivitas', 'Isi judul/deskripsi dan pilih Angka atau Checklist sesuai catatan.'),
        $step('Simpan catatan', 'Catatan langsung tersimpan tanpa keputusan penilai dan tidak masuk nilai KPI.'),
    ], ['Aktivitas dapat dilihat sesuai akses; tidak menambah bobot KPI.'], [
        $problem('Ingin mengubah atau menghapus', 'Edit sampai 3 hari dan hapus sampai 1 hari sejak dibuat sesuai syarat sistem. Cara catat tidak dapat diganti setelah simpan.'),
    ], [], ['isi-entry']),

    'komposisi' => $flow('Menyiapkan komposisi KPI bulanan', 'Tentukan porsi Tugas dan Hasil sebelum membagi bobot pekerjaan.', 'persiapan',
        ['Pastikan role/orang, divisi, dan bulan yang akan dinilai benar.'], [
            $step('Pilih bulan dan penerima KPI', 'Buka Komposisi KPI, pilih bulan, role FO/AM/Korwil atau orang Staff/Kadiv sesuai kewenangan.', 'komposisi'),
            $step('Periksa anggaran divisi', 'Form memakai total 100% di dalam divisi. FO/AM/Korwil: hasil tiap divisi menyumbang maksimal 25 poin. Staff/Kadiv: divisi sendiri tanpa dibagi empat.'),
            $step('Tentukan bagian Tugas dan Hasil', 'Contoh Finance: isi Tugas 40%, sehingga Hasil otomatis 60%. Untuk FO, kontribusi maksimalnya menjadi 10 poin Tugas dan 15 poin Hasil ke KPI akhir.'),
            $step('Simpan dan bagi bobot', 'Contoh bagian Tugas 40 dibagi 24+16; Hasil 60 dibagi 36+24. Total bobot setiap bagian harus sesuai komposisi; konversi ke kontribusi akhir dihitung sistem.'),
            $step('Lanjutkan penyiapan', 'Buat tugas dan susun indikator Hasil pada bulan yang sama. Periksa kelengkapan setelah keduanya diatur.'),
        ], ['Anggaran bobot menjadi acuan pembuatan Tugas dan indikator Hasil.'], [
            $problem('Bagian Tugas/Hasil bernilai 0', 'Bagian tersebut tidak digunakan. Jangan menyisakan bobot pada bagian yang porsinya nol.'),
            $problem('Komposisi kosong atau total belum sesuai', 'Lengkapi komposisi/bobot. Jangan memindahkan porsi divisi yang belum lengkap ke divisi lain.'),
        ], [$ref('komposisi', [1, 2, 3])], ['membuat-tugas', 'indikator-hasil']),

    'atur-bobot' => $flow('Mengubah bobot atau target personal', 'Sesuaikan kebutuhan orang tertentu sambil menjaga total anggaran divisi.', 'tugas',
        ['Kadiv mengubah divisinya sendiri; akses bobot personal juga tersedia untuk Superadmin.', 'Periksa periode dan status penguncian.'], [
            $step('Pilih penerima dan bulan', 'Buka Tugas & Bobot Personal, cari orang, lalu buka pengaturan personal yang tersedia.', 'atur-bobot'),
            $step('Periksa anggaran', 'Lihat total bobot terhadap komposisi. Periode lama tanpa komposisi dapat mengikuti total 100 per orang.'),
            $step('Ubah pembagian dan target', 'Contoh total 40: bobot 24+16 dapat diubah menjadi 32+8. Isi target personal jika kebutuhan penerima berbeda.'),
            $step('Simpan dan periksa kembali', 'Pastikan total benar dan perubahan hanya mengenai orang/tugas divisi yang dimaksud.'),
        ], ['Bobot orang atau divisi lain tetap mengikuti pengaturannya sendiri.'], [
            $problem('Total bobot ditolak', 'Cocokkan kembali dengan komposisi; pada periode lama perhitungkan bobot dari divisi lain.'),
            $problem('Tidak dapat mengubah data', 'Periksa kewenangan, pembekuan penerima, dan finalisasi bulan.'),
        ], [$ref('atur-bobot')], ['kpi-tim']),

    'edit-tugas' => $flow('Mengubah atau menonaktifkan tugas', 'Periksa riwayat isian sebelum mengubah pengaturan tugas yang berjalan.', 'tugas',
        ['Anda memiliki akses pengelolaan tugas tersebut.'], [
            $step('Buka tugas yang dikelola', 'Cari tugas pada Tugas & Bobot Personal, lalu buka detailnya.', 'atur-bobot'),
            $step('Periksa isian dan lampiran', 'Pastikan apakah sudah ada nilai, keputusan, atau lampiran.'),
            $step('Ubah bagian yang tersedia', 'Sebelum ada isian, struktur inti dapat diubah sesuai izin. Setelah ada isian/bukti/keputusan, struktur terkunci; judul/deskripsi masih dapat diperjelas.'),
            $step('Periksa dampak sebelum simpan', 'Penonaktifan atau penghapusan mengikuti aksi dan syarat pada detail tugas. Periksa penerima dan periode yang terdampak.'),
        ], ['Riwayat yang sudah masuk tetap mengikuti penguncian dan aturan sistem.'], [
            $problem('Pengaturan inti terkunci', 'Jangan mengganti jenis perhitungan pekerjaan yang sudah berisi data. Koordinasikan kebutuhan koreksi dengan pengelola.'),
        ], [], ['atur-bobot']),

    'kpi-tim' => $flow('Memantau nilai dan kelengkapan tim', 'Cari penyebab nilai melalui rincian orang, tugas, dan divisi.', 'penilaian',
        ['Pilih bulan dan cakupan tim sesuai kewenangan.'], [
            $step('Buka hasil tim', 'Buka KPI Tugas Tim atau Rekonsiliasi KPI Tugas & Hasil untuk gabungan.', 'kpi-tim'),
            $step('Pilih orang dan buka rincian', 'Gunakan filter yang tersedia. Periksa sumber nilai, target/batas, bobot, dan keputusan.'),
            $step('Telusuri bagian yang bermasalah', 'Bedakan nilai 0 dari data Belum lengkap. Periksa isian yang belum diputuskan dan indikator yang belum tersedia.'),
            $step('Tindak lanjuti sesuai kewenangan', 'Selesaikan penilaian atau data yang menjadi tanggung jawab Anda; gunakan Ekspor Tugas Tim (Excel) dari halaman KPI Tim bila memerlukan rekap tugas anggota, atau koordinasikan pengaturan/koreksi kepada pengelolanya.'),
        ], ['Anda dapat menjelaskan penyebab capaian tanpa hanya mengandalkan total KPI.'], [
            $problem('Tidak dapat melihat orang tertentu', 'Periksa role, divisi, dan cabang yang dikelola. Hak melihat tidak otomatis memberi hak mengubah/menilai.'),
        ], [$ref('kpi-tim', [1])], ['rekonsiliasi']),

    'rekonsiliasi' => $flow('Memeriksa gabungan Tugas & Hasil', 'Baca kontribusi, lengkapi data, dan ekspor hasil sesuai periode.', 'penilaian',
        ['Gunakan bulan dan role yang sama dengan penilaian yang diperiksa.'], [
            $step('Buka rekonsiliasi gabungan', 'Pilih bulan dan role pada Rekonsiliasi KPI Tugas & Hasil.', 'rekonsiliasi'),
            $step('Periksa ringkasan dan rincian', 'Lihat bagian Tugas/Hasil dan kontribusi per divisi. Skor indikator tidak sama dengan total KPI.'),
            $step('Selesaikan kelengkapan', 'Telusuri komposisi, bobot, target/batas, nilai, pembanding, dan keputusan tugas yang belum selesai.'),
            $step('Ekspor atau tindak lanjuti final', 'Ekspor mengikuti cakupan akses. Finalisasi/pembukaan final dilakukan Superadmin setelah syarat terpenuhi.'),
        ], ['Anda mengetahui apakah hasil masih berjalan, belum lengkap, atau sudah final.'], [
            $problem('Bagian/divisi belum tersedia', 'Lengkapi sumbernya. Porsi yang hilang tidak dibagikan ulang ke bagian lain.'),
            $problem('Perlu mengubah bulan final', 'Superadmin membuka final dahulu, kemudian perubahan diperiksa dan bulan difinalkan kembali.'),
        ], [$ref('rekonsiliasi')], ['kpi-tim', 'finalisasi']),
];

// Essential decisions stay visible; optional explanations can remain collapsed.
foreach ([1, 3, 4] as $index) {
    $flows['isi-entry']['steps'][$index]['branches'] = $flows['isi-entry']['steps'][$index]['conditions'];
    $flows['isi-entry']['steps'][$index]['conditions'] = [];
}

$taskCases = [
    'membuat-tugas' => ['Membuat dan membagikan tugas', 'Siapkan tugas divisi, pilih penerima, dan bagikan dengan bobot default.', 'Angka atau Checklist sesuai kebutuhan', 'Sekali/Harian/Kumulatif sesuai pekerjaan', 'Penerima sendiri atau Atasan langsung', 'Isi target jika Angka', 'Pilih pola yang sesuai pada contoh tugas sekali, harian, atau kumulatif.'],
    'tugas-sekali' => ['Membuat tugas sekali selesai', 'Untuk satu pekerjaan yang dinilai tercapai atau belum.', 'Angka', 'Sekali', 'Penerima tugas sendiri', '10 dokumen', 'Diterima 8 dari target 10 → 0%; diterima 10 atau lebih → 100%. Untuk pekerjaan selesai/tidak, gunakan Checklist + Sekali.'],
    'tugas-harian' => ['Membuat tugas harian', 'Untuk pekerjaan yang harus tercapai pada setiap hari kerja.', 'Angka', 'Harian', 'Penerima tugas sendiri', '5 kunjungan per hari', 'Jika 4 dari 5 hari kerja yang dihitung mencapai target → 80%. Kelebihan satu hari tidak menutup hari lain.'],
    'tugas-kumulatif' => ['Membuat target kumulatif', 'Untuk menilai total capaian satu periode secara proporsional.', 'Angka', 'Kumulatif', 'Penerima tugas sendiri', '10 dokumen selama periode', 'Diterima 8 dari target 10 → 80%; 12 → 100%. Isian berupa total, bukan tambahan transaksi.'],
    'tugas-diisi-atasan' => ['Membuat checklist yang diisi atasan', 'Contoh kegiatan FO yang langsung diperiksa dan diisi AM.', 'Checklist', 'Harian', 'Atasan langsung', 'Tidak diperlukan untuk Checklist', 'AM mengisi Terima/Tidak terima per FO. Kiriman langsung final dan riwayat tetap milik FO.'],
];
foreach ($taskCases as $slug => [$title, $summary, $tracking, $repeat, $input, $target, $example]) {
    $flows[$slug] = $flow($title, $summary, 'tugas',
        ['Siapkan komposisi bulan/divisi dengan porsi Tugas lebih dari 0. Contoh Finance: Tugas 40% dalam divisi.', 'Kadiv menugaskan FO/AM/Korwil dan Staff divisi sendiri. Ketua/Direktur menugaskan Kadiv/Korwil.'], [
            $step('Buka pembuatan tugas', 'Masuk Bikin Tugas KPI. Pilih divisi, isi judul/deskripsi, lalu pilih Bulan KPI (awal: bulan berjalan). Semua tanggal tugas baru harus berada dalam bulan tersebut.', 'membuat-tugas'),
            $step('Atur cara kerja tugas', 'Ikuti pilihan contoh berikut. Sesuaikan angka, satuan, dan periode dengan pekerjaan sebenarnya.', null,
                ['Sekali: isi satu Tanggal Tugas. Harian/Kumulatif: isi tanggal mulai dan selesai dalam Bulan KPI; selesai paling lambat akhir bulan. Mengubah bulan mengosongkan tanggal di luar bulan baru.', 'Checklist tidak dipadukan dengan Kumulatif.'], [
                    ['Cara Tracking', $tracking], ['Jenis satuan', 'Angka biasa/Rupiah/Persen sesuai pekerjaan; label contoh: dokumen atau kunjungan'],
                    ['Pengulangan', $repeat], ['Jadwal', $repeat === 'Sekali' ? 'Contoh Tanggal Tugas tanggal 20 pada Bulan KPI terpilih: isi pada tanggal 20; keputusan atasan boleh kemudian. Rapat tanggal lain dibuat sebagai tugas Sekali terpisah.' : 'Contoh mulai tanggal 16 sampai akhir Bulan KPI terpilih (atau lebih awal). Harian mengikuti kalender hari kerja; Kumulatif satu isian total.'], ['Diisi oleh', $input], ['Target', $target],
                ]),
            $step('Tentukan bukti dan bobot', 'Tentukan apakah bukti diperlukan dan isi bobot asli tugas.', null,
                ['Tidak diperlukan: tanpa file. Opsional: boleh menambahkan bukti. Wajib: bukti harus tersedia saat pengiriman.', 'Jika hanya satu tugas, gunakan seluruh porsi Tugas. Jika beberapa tugas, jumlah bobotnya tetap harus sesuai komposisi.'],
                [['Lampiran', 'Tidak diperlukan/Opsional/Wajib sesuai bukti pekerjaan'], ['Bobot default', 'Contoh porsi Tugas 40: satu tugas berbobot 40; atau dua tugas 24 dan 16']]),
            $step('Pilih penerima', 'Filter role dan cabang, pilih satu atau massal, lalu keluarkan penerima yang tidak ditugaskan. Untuk tugas Angka, isi Target umum dan klik Isi target yang kosong. Berlaku bagi semua penerima terpilih, termasuk yang tersembunyi oleh filter; target yang sudah terisi, termasuk 0, tetap dipertahankan. Target berbeda bisa diedit per orang. Jika memilih penerima tambahan, klik lagi untuk mengisi targetnya. Periksa daftar akhir.'),
            $step('Periksa pembagian bobot penerima', 'Kadiv/Superadmin melihat kelompok penerima dengan role, jatah, dan pembagian tugas lama yang sama. Periksa kelompok berbeda dan nama anggotanya. Jika bobot baru melebihi jatah, buka Sesuaikan Bobot Lama sebelum menyimpan.', null, ['Contoh 205 FO: jatah Tugas 20%, tugas lama 20%, tugas baru 5%. Ubah tugas lama menjadi 15% pada kelompok tersebut; total tepat 20%. Satu bobot default tugas baru berlaku bagi semua penerima terpilih.', 'Tanpa penyesuaian massal, total kurang dari jatah boleh disimpan untuk pembuatan bertahap. Jika penyesuaian massal dibuka, semua kelompok wajib tepat sesuai jatah. Kelompok tanpa komposisi perlu dilengkapi dahulu.', 'Perubahan hanya bobot personal tugas divisi/bulan terpilih. Kontribusi seluruh bulan ikut berubah, termasuk laporan diterima; isian, target, dan keputusan tetap utuh. Jika pratinjau kedaluwarsa, muat ulang dan periksa kembali.']),
            $step('Simpan dan periksa distribusi', 'Pastikan total bobot sesuai komposisi dan penerima benar. Simpan, lalu periksa Tugas & Bobot Personal.', 'atur-bobot'),
            $step('Pantau pengisian dan capaian', $example, null, ['Diisi sendiri: penerima mengirim, atasan berwenang memutuskan.', 'Diisi atasan: atasan mengisi dan mengirim keputusan langsung final.']),
        ], ['Tugas mendatang tampil di Akan Datang dan belum dapat diisi. Pada jadwalnya, tugas belum diisi tampil di Perlu Dikerjakan. Laporan serta jadwal terlewat tampil di KPI Saya → tab Riwayat Tugas.', $example],
        array_merge($taskProblems, [$problem('Jumlah bobot tidak sesuai', 'Periksa anggaran Tugas pada komposisi dan bobot tugas lain penerima. Jangan mengubah komposisi hanya untuk menutup kesalahan pembagian.')]),
        [$ref('setting-tugas'), $ref('membuat-tugas', [2])], ['atur-bobot', 'kpi-tim']);
    if ($slug === 'tugas-kumulatif') {
        $flows[$slug]['steps'][5]['branches'] = ['Kumulatif memakai satu isian total. Isian awal selama periode; koreksi hanya pada hari pengisian yang sama saat masih menunggu keputusan. Setelah final, isian tidak dapat ditambah melalui pengisian biasa.'];
    }
}

$flows['indikator-hasil'] = $flow('Menyiapkan indikator Hasil', 'Tentukan penerima dan sumber, lalu pilih contoh pengaturan sesuai kebutuhan.', 'persiapan',
    ['Siapkan komposisi Hasil. Contoh Finance: Tugas 40% dan Hasil 60% dalam divisi.', 'Kadiv mengatur indikator divisinya; Staff memakai template per orang, FO/AM/Korwil memakai template role.'], [
        $step('Periksa field yang akan digunakan', 'Periksa jenis isian dan sumber nilai indikator. Kadiv/Superadmin dapat menyiapkan master melalui Field Laporan sesuai kewenangan. Direktur dapat memakai Tambah Indikator langsung pada template Kadiv yang dipilih. Untuk perubahan master indikator, Direktur menghubungi Superadmin.', 'field-laporan', ['Indikator lama yang sudah tidak relevan dapat diarsipkan dari katalog oleh pengelolanya. Indikator tidak ditawarkan untuk template baru, tetapi tetap berjalan pada template yang sudah memakai. Pulihkan lewat filter Diarsipkan jika diperlukan kembali.']),
        $step('Pilih template dan bulan', 'Gunakan Template per Role untuk FO/AM/Korwil atau Template per Orang untuk Staff/Kadiv. Pilih bulan dan subjek yang benar. Status Draf — belum aktif berarti belum dihitung; Aktif dengan tambahan draf berarti hanya indikator aktif yang sudah digunakan.', 'indikator-hasil', ['Khusus Direktur yang menilai Kadiv: gunakan Tambah Indikator pada template Kadiv. Divisi dan kategori mengikuti Kadiv yang dipilih; tidak perlu kategori Direktur. Indikator baru berstatus Belum digunakan sampai dipilih, disimpan, dan diaktifkan.']),
        $step('Tentukan penggunaan dan bobot', 'Aktifkan Gunakan indikator. Centang Masuk penilaian KPI untuk indikator yang menyumbang nilai; isi bobot asli sesuai bagian Hasil. Penghitung di atas daftar menunjukkan porsi Hasil, bobot terpakai, dan sisa atau kelebihan secara langsung.', null, ['Pembanding boleh digunakan tanpa masuk penilaian dan tanpa bobot KPI.', 'Contoh bagian Hasil 60 dibagi bobot 36 dan 24.', 'Draf boleh disimpan saat bobot belum sesuai; peringatan menyebut kekurangan atau kelebihannya. Draf belum dihitung. Simpan perubahan terlebih dahulu, lalu aktifkan setelah bobot memenuhi aturan.']),
        $step('Pilih kebutuhan penilaian', 'Lanjutkan ke contoh Rasio, Batas tetap, Batas dari Excel, Persen pembanding, atau Lulus/gagal. Setiap contoh memandu sampai unggahan dan hasil.'),
        $step('Periksa sebelum aktivasi', 'Draf belum dihitung. Setelah pengaturan benar, simpan dan aktifkan; indikator aktif terkunci.'),
    ], ['Anda mengetahui template, sumber, dan contoh metode yang perlu diikuti.'], $resultProblems,
    [$ref('indikator-hasil')], ['hasil-rasio', 'batas-tetap', 'batas-upload', 'batas-pembanding', 'hasil-lulus-gagal']);

$resultCases = [
    'hasil-rasio' => [
        'title' => 'Menilai pencapaian terhadap target', 'summary' => 'Gunakan Rasio untuk jumlah hasil yang dibandingkan dengan target.',
        'field' => 'Pencapaian, angka, sumber Diupload Kadiv; contoh kode pencapaian.',
        'settings' => [['Metode', 'Rasio'], ['Arah', 'Makin besar bagus'], ['Data yang digunakan', 'Data sendiri'], ['Tingkat data', 'Per orang']],
        'data' => [['pencapaian_nilai', '8'], ['pencapaian_target', '10']],
        'result' => 'Nilai 8 ÷ target 10 = 80%. Nilai 12 tetap 100%; kelebihan tidak menambah skor.',
        'conditions' => ['Arah Makin kecil bagus tidak membalik rumus Rasio. Untuk batas maksimal, gunakan Ambang atau Lulus/gagal.'],
        'refs' => [$ref('metode-hasil', [0]), $ref('target-upload')],
    ],
    'hasil-realisasi' => [
        'title' => 'Membatasi laporan dengan realisasi resmi', 'summary' => 'Nilai yang dinilai dibatasi angka realisasi resmi sebelum dibandingkan target.',
        'field' => 'Indikator angka bersumber form laporan FO yang menyediakan nilai laporan terpisah; contoh kode pendapatan.',
        'settings' => [['Metode', 'Batasi ke realisasi'], ['Data yang digunakan', 'Data sendiri'], ['Tingkat data', 'Per orang pada template role']],
        'data' => [['pendapatan_target', '3000000'], ['pendapatan_realisasi', '2400000']],
        'result' => 'Laporan yang disetujui Rp3,1 juta dibatasi Rp2,4 juta; target Rp3 juta → 80%. Jika laporannya Rp2 juta → 66,67%.',
        'conditions' => ['Nilai laporan berasal dari laporan FO yang disetujui, bukan diisi ulang sebagai nilai unggahan.', 'Tidak tersedia pada template per orang. Sumber upload tidak menyediakan nilai dan realisasi pembatas terpisah pada kalkulator sekarang.'],
        'refs' => [$ref('metode-hasil', [1]), $ref('target-upload', [1])],
    ],
    'batas-tetap' => [
        'title' => 'Menetapkan batas maksimal yang sama', 'summary' => 'Contoh pengeluaran maksimal Rp1 juta untuk semua penerima template.',
        'field' => 'Pengeluaran, angka, sumber Diupload Kadiv; contoh kode pengeluaran.',
        'settings' => [['Metode', 'Ambang bertahap'], ['Arah', 'Makin kecil bagus'], ['Batas penilaian', '1000000'], ['Bentuk batas', 'Angka tetap'], ['Indikator pembanding', 'Tidak diperlukan'], ['Data yang digunakan', 'Data sendiri']],
        'data' => [['pengeluaran_nilai', '1200000']],
        'result' => 'Pengeluaran Rp1,2 juta melewati batas Rp1 juta sebesar 20% → skor indikator 80%.',
        'conditions' => ['Jika harus langsung 0% ketika melampaui batas, pilih Lulus/gagal.', 'Untuk batas minimal, pilih Makin besar bagus.'],
        'refs' => [$ref('batas-tetap', [1, 2]), $ref('metode-hasil', [2, 3])],
    ],
    'batas-upload' => [
        'title' => 'Menetapkan batas berbeda lewat Excel', 'summary' => 'Untuk penerima yang memiliki batas nominal berbeda pada periode yang sama.',
        'field' => 'Pengeluaran, angka, sumber Diupload Kadiv; contoh kode pengeluaran.',
        'settings' => [['Metode', 'Ambang bertahap'], ['Arah', 'Makin kecil bagus'], ['Batas penilaian', 'Kosongkan'], ['Bentuk batas', 'Angka tetap'], ['Data yang digunakan', 'Data sendiri']],
        'data' => [['pengeluaran_nilai', '1200000'], ['pengeluaran_ambang', '1000000']],
        'sheet' => ['headers' => ['Penerima contoh', 'pengeluaran_nilai', 'pengeluaran_ambang'], 'rows' => [['A', '1200000', '1000000'], ['B', '1200000', '1500000']]],
        'result' => 'Pengeluaran sama Rp1,2 juta: penerima A mendapat 80%, penerima B mendapat 100%.',
        'conditions' => ['Lulus/gagal memakai kolom _batas, bukan _ambang.', 'Batas template yang diisi akan mengalahkan batas unggahan. Nol bukan kosong.'],
        'refs' => [$ref('batas-upload', [1, 2])],
    ],
    'batas-pembanding' => [
        'title' => 'Membuat batas persen dari field lain', 'summary' => 'Contoh pengeluaran maksimal 10% dari pendapatan; kedua field diunggah.',
        'field' => 'Siapkan dua field angka sumber Diupload Kadiv: pendapatan dan pengeluaran.',
        'settings' => [['Metode Pengeluaran', 'Ambang bertahap'], ['Arah', 'Makin kecil bagus'], ['Batas penilaian', '10 (berarti 10%)'], ['Bentuk batas', 'Persen dari field lain'], ['Indikator pembanding', 'Pendapatan'], ['Data kedua field', 'Per orang, Data sendiri'], ['Pendapatan', 'Gunakan indikator aktif; boleh tidak Masuk penilaian KPI dan tanpa bobot KPI']],
        'data' => [['pendapatan_nilai', '10000000'], ['pengeluaran_nilai', '1200000']],
        'activateAction' => 'Periksa bobot dan pengaturan. Simpan lalu aktifkan Pendapatan dan Pengeluaran pada bulan/subjek yang sama; draf belum dihitung.',
        'result' => 'Batas = 10% × Rp10 juta = Rp1 juta. Pengeluaran Rp1,2 juta → skor indikator 80%. Tidak perlu kolom pengeluaran_ambang.',
        'conditions' => ['Pendapatan dipakai sebagai nilai mentah, bukan skor atau bobotnya.', 'Pendapatan kosong membuat batas belum dapat dihitung; pendapatan 0 menghasilkan batas 0.'],
        'refs' => [$ref('batas-pembanding', [3, 4, 5])],
    ],
    'hasil-lulus-gagal' => [
        'title' => 'Menilai dengan Lulus/gagal', 'summary' => 'Untuk ketentuan yang harus dipenuhi sepenuhnya, tanpa skor tengah.',
        'field' => 'Indikator angka sumber Diupload Kadiv; contoh kode lelang dengan satuan persen.',
        'settings' => [['Metode', 'Lulus/gagal'], ['Arah', 'Makin kecil bagus'], ['Batas penilaian', '5'], ['Bentuk batas', 'Angka tetap'], ['Data yang digunakan', 'Data sendiri']],
        'data' => [['lelang_nilai', '5.01']],
        'result' => 'Batas maksimal 5: nilai 5 lulus (100%); nilai 5,01 gagal (0%). Tepat di batas dianggap lulus.',
        'conditions' => ['Batas dapat pula berasal dari Excel atau persen pembanding; ikuti kasus batas terkait.', 'Perbandingan Lulus/gagal memakai pembulatan dua desimal.'],
        'refs' => [$ref('metode-hasil', [2, 3])],
    ],
    'hasil-laporan' => [
        'title' => 'Menggunakan angka dari laporan harian', 'summary' => 'Pilih penjumlahan aktivitas atau nilai terakhir untuk posisi/saldo.',
        'field' => 'Field angka sumber Diisi di laporan harian untuk AM/Korwil/Staff/Kadiv; contoh kode aktivitas.',
        'settings' => [['Metode', 'Rasio'], ['Cara menggabungkan', 'Dijumlah untuk transaksi; Nilai terakhir untuk posisi'], ['Data yang digunakan', 'Data sendiri'], ['Tingkat data', 'Per orang']],
        'data' => [['aktivitas_target', '100']],
        'result' => 'Data harian 10, 20, 30: Dijumlah memakai 60 → 60%; Nilai terakhir memakai 30 → 30%, terhadap target 100.',
        'conditions' => ['Nilai berasal dari laporan harian; tidak ada kolom aktivitas_nilai untuk diunggah.', 'Nilai terakhir untuk sumber form FO belum didukung.'],
        'refs' => [$ref('sumber-data', [0, 1, 2])],
    ],
    'hasil-otomatis' => [
        'title' => 'Menggunakan kepatuhan laporan otomatis', 'summary' => 'Nilai dan target dihitung dari kelengkapan pelaporan harian.',
        'field' => 'Indikator angka untuk kepatuhan laporan harian.',
        'settings' => [['Metode', 'Rasio'], ['Sumber otomatis', 'Otomatis: kepatuhan laporan harian'], ['Data yang digunakan', 'Data sendiri']],
        'data' => [], 'dataAction' => 'Periksa kalender/periode serta kelengkapan laporan harian. Nilai dan target berasal dari sistem, tidak diunggah manual.',
        'result' => 'Rincian menggunakan jumlah laporan yang memenuhi ketentuan dibanding target laporan periode tersebut.',
        'conditions' => ['Sumber otomatis ini berlaku pada indikator angka dengan metode Rasio.'],
        'refs' => [$ref('sumber-data', [0])],
    ],
    'hasil-gabungan' => [
        'title' => 'Menggunakan capaian FO bawahan', 'summary' => 'Gabungkan capaian dan target FO pada cabang yang dikelola.',
        'field' => 'Indikator angka dari laporan FO beserta target FO yang sudah disiapkan.',
        'settings' => [['Template', 'Role AM/Korwil yang menyediakan cakupan bawahan'], ['Metode', 'Rasio'], ['Data yang digunakan', 'Jumlah bawahan']],
        'data' => [], 'dataAction' => 'Pastikan laporan FO sudah disetujui dan target tiap FO disiapkan melalui Target & Nilai role FO. Jangan mengunggah total kembali sebagai data sendiri AM/Korwil.',
        'result' => 'FO A mencapai 8/10, FO B mencapai 9/30 → (8+9) ÷ (10+30) = 42,5%, bukan rata-rata persentase keduanya.',
        'conditions' => ['Jumlah bawahan tidak tersedia pada template per orang.', 'Jumlah seluruh FO memiliki ketentuan dukungan tersendiri; periksa penjelasan sebelum memilih cakupan tersebut.'],
        'refs' => [$ref('sumber-data', [3, 4, 5])],
    ],
];
foreach ($resultCases as $slug => $case) {
    $steps = [
        $step('Periksa atau siapkan field', $case['field'].' Kode contoh menyesuaikan kode field sebenarnya. Jika tidak berwenang menyiapkan field, hubungi pengelolanya.', 'field-laporan'),
        $step('Pilih template dan periode', 'Buka template role FO/AM/Korwil atau template per orang Staff/Kadiv sesuai kewenangan. Pilih bulan, subjek, dan divisi yang sama dengan komposisi.', 'indikator-hasil'),
        $step('Atur indikator dan metode', 'Aktifkan Gunakan indikator dan Masuk penilaian KPI. Jika hanya satu indikator yang dinilai, bobotnya memakai seluruh porsi Hasil (contoh 60). Jika beberapa indikator, bagi bobotnya, misalnya 36+24; total harus sesuai porsi Hasil.', null, $case['conditions'], $case['settings']),
        $step('Simpan lalu aktifkan', $case['activateAction'] ?? 'Periksa ringkasan bobot dan pilihan efektif. Simpan draf, lalu aktifkan indikator yang benar; draf belum dihitung.'),
    ];
    if ($case['data']) {
        $steps[] = $step('Unduh template Target & Nilai', 'Pilih bulan, role/orang, dan tingkat data yang sama. Unduh file baru dari halaman Target & Nilai.', 'target-upload');
        $steps[] = $step('Isi lalu unggah', 'Pertahankan identitas dan nama kolom. Isi contoh berikut pada penerima yang benar; unggah dan periksa ringkasan impor.', null,
            ['File .xlsx/.xls/.csv maksimal 5 MB. Gunakan angka tanpa pemisah ribuan dan tanpa tanda %.', 'Sel kosong tidak menghapus nilai tersimpan; angka 0 adalah nilai nyata.'], isset($case['sheet']) ? [] : $case['data'], [], $case['sheet'] ?? null);
    } else {
        $steps[] = $step('Lengkapi data sumber', $case['dataAction']);
    }
    $steps[] = $step('Periksa batas dan skor hasil', $case['result'].' Buka rincian pada Rekonsiliasi KPI Tugas & Hasil.', 'rekonsiliasi');
    $flows[$slug] = $flow($case['title'], $case['summary'], 'hasil',
        ['Komposisi bulan/subjek sudah disiapkan dan bagian Hasil lebih dari 0 untuk indikator yang masuk penilaian.', 'Kadiv mengikuti divisinya; Direktur mengatur Kadiv melalui template per orang sesuai akses.'],
        $steps, [$case['result'], 'Skor indikator bukan total KPI. Kontribusinya mengikuti bobot yang Anda tetapkan.'],
        $resultProblems, $case['refs'], ['target-upload', 'rekonsiliasi']);
}

$flows['target-upload'] = $flow('Mengisi atau memperbarui target dan nilai', 'Unduh file yang sesuai pengaturan, isi, unggah, lalu periksa kelengkapannya.', 'hasil',
    ['Indikator sudah aktif pada bulan/subjek yang benar.', 'Siapkan nilai mentah, target, atau batas sesuai metode indikator.'], [
        $step('Pilih cakupan', 'Buka Target & Nilai per Role/Orang. Pilih bulan, role/orang, divisi, dan tingkat data yang tersedia.', 'target-upload'),
        $step('Unduh template', 'Gunakan unduhan dari halaman tersebut, bukan file modul Data Resmi. Nilai tersimpan ikut dimuat.'),
        $step('Isi kolom yang berlaku', 'Pertahankan identitas dan nama kolom. Gunakan _nilai untuk sumber upload, _target untuk Rasio, _ambang/_batas saat batas template kosong.'),
        $step('Unggah dan periksa ringkasan', 'Unggah .xlsx/.xls/.csv maksimal 5 MB. Periksa baris yang gagal; kosong tidak menghapus data lama dan unggahan ulang bukan penambahan transaksi.'),
        $step('Periksa hasil', 'Periksa tabel kelengkapan dan rincian rekonsiliasi pada bulan yang sama.', 'rekonsiliasi'),
    ], ['Data yang diisi diperbarui sesuai ringkasan impor.'], $resultProblems,
    [$ref('target-upload', [1, 2])], ['rekonsiliasi']);

$flows['data-resmi'] = $flow('Menggunakan Data Resmi laporan', 'Unggah data resmi atau periksa perbandingannya sesuai kewenangan.', 'penilaian',
    ['Modul Data Resmi berbeda dari Target & Nilai KPI Hasil.'], [
        $step('Buka menu yang sesuai', 'Pengelola memakai Upload Data Resmi; pemeriksa memakai Rekonsiliasi pada kelompok Data Resmi.', 'data-resmi'),
        $step('Siapkan data bila memiliki akses unggah', 'Unduh template dari Upload Data Resmi, isi kolom dan periode yang diminta, lalu unggah.'),
        $step('Periksa ringkasan dan perbandingan', 'Baca hasil impor dan telusuri selisih laporan dengan data resmi. Pengguna hanya lihat mengikuti cakupan yang tersedia.'),
    ], ['Perbandingan laporan dan data resmi dapat diperiksa. Untuk total KPI, gunakan rekonsiliasi gabungan.'], [
        $problem('File tidak sesuai', 'Unduh format dari modul tujuan. Jangan menukar file Data Resmi dengan Target & Nilai KPI Hasil.'),
    ], [], ['rekonsiliasi']);

$flows['set-hari-kerja'] = $flow('Menyiapkan kalender hari kerja', 'Tandai hari kerja/libur dan pahami dampaknya terhadap capaian harian.', 'persiapan',
    ['Periksa kalender organisasi pada bulan yang dikelola.'], [
        $step('Pilih bulan', 'Buka Set Hari Kerja dan pilih periode.', 'set-hari-kerja'),
        $step('Atur hari kerja dan libur', 'Tandai tanggal sesuai kalender yang benar. Periksa dampak sebelum mengubah periode berjalan.', null, ['Jika mulai operasional tanggal 16 dan tanggal 15 hanya persiapan, tandai kewajiban mulai tanggal 16. Tanggal sebelum mulai tidak otomatis dikecualikan jika masih ditandai hari kerja.', 'Hari ini sudah masuk pembagi; tanggal mendatang belum. Tugas Harian juga mengikuti rentang tanggal tugas.']),
        $step('Periksa capaian yang menggunakan kalender', 'Contoh 4/5 hari tercapai → 80%. Jika hari kelima yang tidak tercapai menjadi libur, capaian menjadi 4/4 → 100%.'),
    ], ['Hari masa depan belum masuk penyebut capaian berjalan; hari libur yang dikeluarkan tidak dihitung.'], [
        $problem('Bulan sudah final', 'Ikuti prosedur pembukaan final sebelum perubahan yang memengaruhi hasil.'),
    ], [], ['komposisi']);

$flows['finalisasi'] = $flow('Memfinalkan atau membuka kembali bulan KPI', 'Simpan hasil bulanan setelah lengkap; buka final bila perlu perubahan yang sah.', 'admin',
    ['Hanya Superadmin dapat memfinalkan atau membuka final.', 'Hanya bulan yang sudah lewat dapat difinalkan; lengkapi komposisi, bobot, dan data terlebih dahulu.', 'Finalkan/Buka final berlaku pada bulan tersebut untuk FO, AM, Korwil, Staff, dan Kadiv; filter role bukan batas tindakan finalisasi.'], [
        $step('Periksa bulan dan kelengkapan', 'Buka rekonsiliasi gabungan, pilih bulan/role, dan periksa data yang belum lengkap.', 'rekonsiliasi'),
        $step('Selesaikan data yang tertunda', 'Pastikan komposisi, bobot, nilai, target/batas, dan keputusan tugas sudah memenuhi persyaratan.'),
        $step('Finalkan dan periksa rekaman', 'Gunakan tindakan finalisasi yang tersedia. Pastikan status bulan menjadi final.'),
        $step('Jika perlu perubahan setelah final', 'Buka final secara eksplisit, lakukan perubahan sah, periksa hasil, kemudian finalkan kembali.'),
    ], ['Riwayat final memakai rekaman penilaian yang stabil.'], [
        $problem('Finalisasi ditolak', 'Baca alasan pada halaman dan selesaikan data/keputusan/periode yang masih menghalangi.'),
    ], [], ['admin-koreksi-data']);

$adminCases = [
    'admin-persiapan' => ['Menyiapkan akun dan cakupan pengguna', 'Pastikan akun aktif, jabatan, divisi, dan cabang sesuai sebelum menyiapkan KPI.', [
        $step('Periksa atau buat akun', 'Buka User, cari akun terlebih dahulu. Jika belum ada, gunakan Tambah Pengguna; isi identitas, role, dan status sesuai kebutuhan. Periksa divisi melalui Set Role KPI.', 'admin-persiapan'),
        $step('Periksa penugasan cabang', 'Buka Branch dan periksa anggota serta penanggung jawab cabang. Manager tanpa Korwil adalah AM; manager dengan tambahan Korwil mengikuti jalur Korwil.'),
        $step('Periksa akses dan penilaian', 'Pastikan pengguna mendapat menu dan penerima/penilai sesuai cakupannya. Akun baru tetap memerlukan komposisi, tugas, template aktif, serta target/nilai yang sesuai.'),
        $step('Jika pengguna sudah memiliki riwayat', 'Ikuti alur role KPI dan mutasi sebelum perubahan jabatan yang memengaruhi penilaian. Jangan membuat akun duplikat untuk menggantikan riwayat lama.'),
    ]],
    'admin-modul-panduan' => ['Mengganti modul PDF per role', 'Perbarui dokumen melalui aplikasi tanpa deploy.', [
        $step('Pilih modul role', 'Buka Modul Panduan, temukan kartu role, lalu periksa versi dan tanggal file aktif.', 'admin-modul-panduan'),
        $step('Siapkan versi dan PDF', 'Isi versi seperti 1.0 atau 1.1. Pilih PDF maksimal 20 MB yang sudah diperiksa isi serta gambarnya.'),
        $step('Terbitkan dan verifikasi', 'Gunakan Terbitkan/Ganti modul sesuai kartu. Setelah berhasil, periksa metadata dan Unduh versi aktif; pengguna memperoleh file ini melalui Panduan Sistem.'),
        $step('Jika pembaruan gagal', 'Periksa pesan, format PDF, ukuran, dan versi, kemudian ulangi. PDF sebelumnya tetap tersedia. Simpan salinan lama jika diperlukan karena UI hanya menyimpan satu versi aktif.'),
    ]],
    'admin-role-kpi' => ['Mengatur role KPI dan mutasi', 'Pastikan jabatan, divisi, dan cabang benar tanpa merusak riwayat.', [
        $step('Buka Set Role KPI', 'Cari pengguna yang akan diperiksa.', 'admin-role-kpi'),
        $step('Periksa jabatan dan penugasan', 'Manager tanpa Korwil adalah AM; manager dengan Korwil diperlakukan sebagai Korwil. Periksa divisi serta cabang.'),
        $step('Lakukan perubahan sesuai prosedur', 'Mutasi mengikuti mekanisme pembekuan/riwayat per penerima. Jangan menjadikan jabatan baru seolah berlaku sejak awal.'),
        $step('Periksa akses dan penilaian', 'Periksa template bulan, penilai, serta akses pengguna setelah perubahan.'),
    ]],
    'admin-koreksi-data' => ['Mengoreksi data atau memulihkan tugas', 'Periksa kesalahan, isi alasan, dan jaga jejak audit.', [
        $step('Cari data yang tepat', 'Buka Panel Koreksi Data, cari nama/judul, lalu saring tanggal/status.', 'admin-koreksi-data'),
        $step('Periksa penguncian dan riwayat', 'Pastikan entry/penerima benar. Buka bulan final terlebih dahulu jika perubahan memengaruhi hasil.'),
        $step('Koreksi dengan alasan', 'Perbarui bagian yang diizinkan dan isi alasan wajib. Untuk tugas terhapus, periksa bagian Tugas Terhapus sebelum Pulihkan.'),
        $step('Periksa ulang hasil', 'Cocokkan nilai, status, dan jejak audit; finalkan kembali bila diperlukan.'),
    ]],
    'admin-kelola-lampiran' => ['Mengelola lampiran tersimpan', 'Periksa file sebelum melakukan penghapusan administratif.', [
        $step('Buka Kelola Lampiran', 'Gunakan filter/pratinjau untuk menemukan berkas.', 'admin-kelola-lampiran'),
        $step('Periksa bukti dan periode', 'Pastikan penerima, tanggal, dan berkas tepat; pertimbangkan kebutuhan bukti penilaian.'),
        $step('Lakukan tindakan yang tersedia', 'Ikuti validasi dan konfirmasi halaman. Penghapusan file berbeda dari koreksi nilai/keputusan.'),
    ]],
];
foreach ($adminCases as $slug => [$title, $summary, $steps]) {
    $flows[$slug] = $flow($title, $summary, 'admin', ['Tindakan administrasi ini khusus Superadmin.'], $steps,
        ['Periksa hasil tindakan dan riwayat yang terkait sebelum melanjutkan pekerjaan.'], [], [$ref($slug)], ['rekonsiliasi']);
}

$flows['pengantar'] = $flow('Memahami asal tugas dan nilai', 'Kenali siapa menyiapkan, siapa mengisi, dan siapa menilai.', 'konteks', [], [
    $step('Tugas disiapkan pengelola', 'Kadiv/pimpinan menyiapkan tugas dan bobot sesuai kewenangan. Penerima melihat tugas yang diberikan kepadanya.'),
    $step('Pengisian mengikuti tugas', 'Penerima mengisi sendiri atau atasan mengisi atas namanya. Data tetap milik penerima.'),
    $step('Keputusan mengikuti penilai', 'Tugas yang diisi sendiri menunggu keputusan atasan berwenang. Pengisian atasan langsung final.'),
    $step('Nilai berasal dari beberapa bagian', 'KPI dapat mencakup Tugas serta Hasil dari laporan/unggahan/sumber otomatis. Lihat rincian agar mengetahui asal nilainya.'),
], ['Mengetahui alur tim tidak memberikan kewenangan tindakan peran lain.'], [], [], ['isi-entry', 'kpi-saya']);
$flows['faq'] = $flow('Mengecek kendala yang sering terjadi', 'Mulai dari kondisi yang Anda alami lalu buka alur terkait.', 'konteks', [], [
    $step('Tentukan masalah', 'Apakah tugas tidak muncul, tombol terkunci, nilai 0, atau data belum lengkap?'),
    $step('Cocokkan konteksnya', 'Periksa bulan, orang, role, pengisi tugas, status keputusan, dan sumber data.'),
    $step('Buka alur pemeriksaan', 'Gunakan Melihat nilai KPI untuk capaian pribadi, Pemantauan tim untuk rincian, atau contoh pengaturan Hasil untuk target/batas.'),
], ['Penyebab yang berbeda memerlukan tindak lanjut yang berbeda.'], $taskProblems, [$ref('faq')], ['kpi-saya', 'kpi-tim', 'target-upload']);

return $flows;
