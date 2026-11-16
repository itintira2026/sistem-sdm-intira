<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Offline authoring only. Downloads serve the published file, never generate a PDF. */
final class GuidePdfDocument
{
    public const ROLES = ['fo', 'kadiv', 'am', 'korwil', 'direktur', 'staff', 'superadmin'];

    public function data(string $role, string $version): array
    {
        if (! in_array($role, self::ROLES, true)) {
            throw new \InvalidArgumentException('Sumber PDF tersedia untuk FO, Kadiv, AM, Korwil, Direktur, Staff, dan Superadmin.');
        }
        $profileRoles = match ($role) {
            'am' => ['manager'], 'korwil' => ['manager', 'korwil'],
            'direktur' => ['direktur_utama', 'direktur_bisnis', 'direktur_operasional'], default => [$role],
        };
        $guide = (new SystemGuide)->forRoles($profileRoles);
        $flows = collect($guide['sections'])->keyBy('slug');
        $main = match ($role) {
            'fo' => ['isi-entry', 'laporan-fo', 'kpi-saya', 'tugas-tambahan'],
            'am', 'korwil' => ['penilaian-tugas', 'isi-atasan', 'validasi-fo', 'isi-entry', 'laporan-harian', 'kpi-saya', 'kpi-tim', 'rekonsiliasi', 'tugas-tambahan'],
            'direktur' => ['komposisi', 'membuat-tugas', 'indikator-hasil', 'target-upload', 'penilaian-tugas', 'isi-atasan', 'set-hari-kerja', 'kpi-tim', 'rekonsiliasi'],
            'staff' => ['isi-entry', 'laporan-harian', 'kpi-saya', 'kpi-tim', 'rekonsiliasi', 'data-resmi', 'tugas-tambahan'],
            'superadmin' => ['admin-persiapan', 'admin-role-kpi', 'set-hari-kerja', 'komposisi', 'membuat-tugas', 'atur-bobot', 'indikator-hasil', 'target-upload', 'data-resmi', 'penilaian-tugas', 'isi-atasan', 'validasi-fo', 'kpi-tim', 'rekonsiliasi', 'admin-koreksi-data', 'finalisasi', 'admin-kelola-lampiran', 'admin-modul-panduan'],
            default => ['komposisi', 'indikator-hasil', 'membuat-tugas', 'atur-bobot', 'target-upload', 'penilaian-tugas', 'isi-atasan', 'kpi-tim', 'rekonsiliasi'],
        };
        $cases = in_array($role, ['fo', 'am', 'korwil', 'staff', 'superadmin'], true) ? [] : ['tugas-sekali', 'tugas-harian', 'tugas-kumulatif', 'tugas-diisi-atasan', 'edit-tugas', 'hasil-rasio', 'hasil-realisasi', 'batas-tetap', 'batas-upload', 'batas-pembanding', 'hasil-lulus-gagal', 'hasil-laporan', 'hasil-otomatis', 'hasil-gabungan'];
        if ($role === 'direktur') {
            $cases = array_values(array_diff($cases, ['hasil-realisasi', 'hasil-gabungan']));
        }
        $images = $role === 'fo' ? [
            'isi-entry' => ['file' => 'fill-task', 'title' => 'Mengisi capaian sendiri', 'cues' => ['Isi capaian sesuai pekerjaan. Contoh Kumulatif: total 8 dari target 10.', 'Tambahkan bukti sesuai ketentuan. Lampiran tugas menerima semua jenis file, maksimal 100 MB.', 'Periksa lalu Kirim Isian. Sesudah dikirim, tunggu keputusan AM.']],
            'laporan-fo' => ['file' => 'fo-report', 'title' => 'Memulai Laporan FO', 'cues' => ['Pilih shift pagi jika sesuai jadwal Anda.', 'Atau pilih shift siang. Jam dan slot mengikuti pilihan yang tersedia.', 'Konfirmasi shift, lalu buka slot yang sedang tersedia. Setelah laporan pertama dibuat, shift tidak dapat diubah.']],
            'kpi-saya' => ['file' => 'my-kpi', 'title' => 'Membaca nilai dan rincian', 'cues' => ['Nilai total contoh 86%. Angka ini memakai data lengkap; bukan jaminan nilai setiap pengguna.', 'Tab Ringkasan KPI menjelaskan nilai, komponen, dan rincian bobot. Tab Riwayat Tugas menampilkan laporan serta keputusan.', 'Buka rincian divisi untuk memeriksa bobot dan capaian. Poin dalam divisi berbeda dengan kontribusi pada KPI akhir. Tugas Tambahan tetap di Tugas Saya.']],
        ] : [
            'komposisi' => ['file' => 'composition', 'title' => 'Komposisi dalam satu divisi', 'cues' => ['Pilih jabatan dan bulan yang akan dinilai.', 'Masukkan porsi Tugas 40. Hasil otomatis 60; total dalam divisi 100%.', 'Simpan komposisi. Setelah itu, bagi bobot Tugas 24+16 dan Hasil 36+24.']],
            'indikator-hasil' => ['file' => 'result-settings', 'title' => 'Pengaturan indikator dan batas pembanding', 'cues' => ['Bobot asli indikator contoh 24, bagian dari porsi Hasil 60.', 'Pilih metode sesuai kebutuhan; contoh Ambang bertahap.', 'Batas 10 dengan bentuk Persen dari field lain dan pembanding Pendapatan berarti 10% dari nilai mentah Pendapatan.']],
            'membuat-tugas' => ['file' => 'create-task', 'title' => 'Menentukan cara pengisian tugas', 'cues' => ['Isi judul yang menjelaskan pekerjaan.', 'Pilih Numeric untuk angka atau Checklist untuk keputusan pekerjaan.', 'Tentukan Diisi oleh: penerima sendiri atau atasan. Lanjutkan mengisi lampiran, bobot, periode, divisi, dan penerima di bagian bawah.']],
        ];
        if (in_array($role, ['am', 'korwil'], true)) {
            $worker = $role === 'am' ? 'FO' : 'AM';
            $images = [
                'penilaian-tugas' => ['file' => $role.'-approval', 'title' => 'Menilai laporan tugas '.$worker, 'cues' => ['Periksa judul, pemilik, tanggal, capaian, target, dan bukti sebelum memilih baris.', 'Pilih Terima atau Tidak terima. Isi alasan jika tidak diterima.', 'Simpan keputusan untuk baris terpilih. Keputusan final; bukan tahap cek sebelum persetujuan lain.']],
                'isi-atasan' => ['file' => $role.'-supervisor', 'title' => 'Mengisi tugas '.$worker.' dari daftar', 'cues' => ['Gunakan pencarian dan filter cabang agar penerima yang tampil benar.', 'Pilih Terima/Tidak terima per penerima. Baris Lewati tidak dikirim; isi angka/bukti jika diminta.', 'Periksa jumlah terpilih, lalu submit. Pengisian ini final atas nama bawahan; tugas pribadi dikirim terpisah.']],
                'validasi-fo' => ['file' => $role.'-validation', 'title' => $role === 'am' ? 'Memeriksa laporan slot FO' : 'Memberi keputusan akhir laporan slot FO', 'cues' => $role === 'am' ? ['Periksa status dan jendela waktu. Cocokkan nama FO dan slot pada header halaman.', 'Setelah memeriksa bukti, pilih Sudah Dicek, Lanjutkan atau Tolak Langsung sesuai laporan.', 'Pilih tindakan yang dilakukan, isi catatan jika diperlukan, lalu Simpan Hasil Cek. Laporan yang dicek menunggu keputusan Korwil; alur ini terpisah dari Tugas KPI.'] : ['Periksa status dan waktu laporan FO pada cabang yang dikelola.', 'Pilih Setuju atau Tolak sesuai bukti. Ini keputusan akhir Laporan FO.', 'Pilih tindakan, isi catatan yang jelas, lalu simpan. FO dapat memperbaiki laporan ditolak dalam jendela 72 jam sejak penolakan.']],
                'laporan-harian' => ['file' => $role.'-daily', 'title' => 'Laporan harian pribadi '.$guide['roleLabel'], 'cues' => ['Periksa tanggal, status, dan batas edit menurut waktu lokal pada form.', 'Isi field dan lampiran pribadi sesuai template aktif.', 'Simpan laporan pribadi. Penilaian tugas bawahan tidak otomatis mengisi form ini.']],
            ];
        } elseif ($role === 'direktur') {
            $images = [
                'komposisi' => ['file' => 'director-composition', 'title' => 'Mengatur komposisi seorang Kadiv', 'cues' => ['Pilih bulan dan jabatan Kadiv. Dropdown komposisi Direktur hanya menyediakan Kadiv.', 'Pilih Kadiv yang dinilai; divisi mengikuti Kadiv tersebut.', 'Isi porsi Tugas, periksa Hasil otomatis, lalu simpan. Contoh 40/60 memakai 100% dalam divisi Kadiv.']],
                'membuat-tugas' => ['file' => 'director-task', 'title' => 'Membagikan tugas kepada Kadiv/Korwil', 'cues' => ['Isi judul dan cara tracking sesuai pekerjaan.', 'Tentukan pengisi, bukti, dan bobot default sesuai komposisi.', 'Pilih Bulan KPI dan pengulangan. Sekali memakai Tanggal Tugas; Harian/Kumulatif memakai rentang dalam bulan tersebut. Di bagian penerima, filter role/cabang, pilih satu atau massal, lalu periksa daftar sebelum simpan.']],
                'indikator-hasil' => ['file' => 'director-results', 'title' => 'Menyusun indikator Hasil Kadiv', 'cues' => ['Pastikan menggunakan Template per Orang, bulan, dan Kadiv yang benar.', 'Periksa porsi KPI Hasil sebagai acuan total bobot indikator.', 'Setelah menyimpan dan memeriksa draf, gunakan Aktifkan draf. Unduh template Target & Nilai per Orang setelah aktivasi.']],
                'batas-pembanding' => ['file' => 'director-result-detail', 'title' => 'Contoh batas persen dari indikator lain', 'cues' => ['Bobot contoh 24 menjadi bagian dari porsi Hasil Kadiv 60.', 'Pilih metode Ambang bertahap untuk penurunan skor saat melewati batas.', 'Batas 10 berarti 10% jika Bentuk batas memakai Persen dari field lain. Pilih Pendapatan sebagai pembanding dan unggah nilai mentah kedua field.']],
                'penilaian-tugas' => ['file' => 'director-approval', 'title' => 'Menilai laporan tugas Kadiv/Korwil', 'cues' => ['Periksa pemilik, tanggal, capaian, target, dan bukti tugas.', 'Pilih baris yang benar, lalu tentukan Terima/Tidak terima dan alasannya.', 'Simpan keputusan. Setelah final, kesalahan memerlukan pemeriksaan koreksi administratif.']],
            ];
        }
        if ($role === 'staff') {
            $images = [
                'isi-entry' => ['file' => 'staff-fill', 'title' => 'Mengisi tugas pribadi Staff', 'cues' => ['Periksa pemilik dan capaian. Contoh Kumulatif: total 8 dari target 10.', 'Tambahkan lampiran sesuai ketentuan tugas.', 'Kirim isian, lalu tunggu keputusan Kadiv. Koreksi biasa hanya pada hari yang sama sebelum keputusan.']],
                'laporan-harian' => ['file' => 'staff-daily', 'title' => 'Laporan harian Staff', 'cues' => ['Periksa status dan batas edit menurut waktu lokal.', 'Isi field serta lampiran pribadi mengikuti template aktif. Jenis dan batas file mengikuti keterangan form.', 'Simpan laporan pribadi. Tugas Saya dan laporan ini diisi terpisah.']],
                'kpi-saya' => ['file' => 'staff-kpi', 'title' => 'Membaca KPI satu divisi', 'cues' => ['Contoh total 86% berasal dari divisi Staff sendiri, tanpa dibagi empat.', 'Periksa porsi serta kontribusi Tugas dan Hasil.', 'Telusuri rincian tugas, target, dan keputusan sebelum menyimpulkan nilai. Contoh baris hanya sebagian penyusun total.']],
            ];
        } elseif ($role === 'superadmin') {
            $images = [
                'admin-persiapan' => ['file' => 'admin-user', 'title' => 'Menyiapkan akun untuk penilaian', 'cues' => ['Isi identitas akun tanpa membuat duplikat pengguna lama.', 'Pilih role yang sesuai. Setelah akun dibuat, periksa divisi di Set Role KPI serta penugasan pada Branch.', 'Periksa seluruh isian sebelum simpan. Gunakan prosedur mutasi jika akun sudah mempunyai riwayat KPI.']],
                'set-hari-kerja' => ['file' => 'admin-calendar', 'title' => 'Memulai kalender pada pertengahan bulan', 'cues' => ['Pilih bulan yang akan dinilai.', 'Tandai tanggal wajib; contoh kalender dimulai tanggal 16, sementara tanggal 15 hanya persiapan.', 'Periksa total tanggal yang ditandai. Nilai berjalan hanya menggunakan tanggal sampai hari ini, bukan seluruh tanggal mendatang.']],
                'komposisi' => ['file' => 'admin-composition', 'title' => 'Memilih role, divisi, dan komposisi', 'cues' => ['Pilih bulan, jabatan, dan divisi. Untuk Staff/Kadiv, pilih orang yang dinilai.', 'Isi porsi Tugas; porsi Hasil otomatis 100 dikurangi Tugas.', 'Simpan komposisi, lalu sesuaikan jumlah bobot Tugas serta Hasil pada bulan dan cakupan yang sama.']],
                'admin-koreksi-data' => ['file' => 'admin-correction', 'title' => 'Koreksi dengan alasan dan jejak audit', 'cues' => ['Periksa nilai dan identitas entry dari halaman sebelumnya; buka final dahulu jika bulan terkunci.', 'Pilih status yang sesuai bukti. Koreksi checklist dan angka mengikuti jenis tugas.', 'Isi alasan wajib dan simpan. Periksa kembali hasil serta audit setelah koreksi.']],
                'finalisasi' => ['file' => 'admin-finalization', 'title' => 'Memeriksa periode sebelum finalisasi', 'cues' => ['Periksa bulan dan status periode. Hanya bulan yang sudah lewat dapat difinalkan.', 'Periksa rincian setiap role dan kelengkapannya. Aksi Finalkan/Buka final berlaku pada bulan tersebut untuk semua role KPI.', 'Gunakan Finalkan bulan setelah pemeriksaan selesai. Untuk perbaikan bulan final, gunakan Buka final, koreksi, periksa ulang, lalu finalkan kembali.']],
                'admin-modul-panduan' => ['file' => 'admin-modules', 'title' => 'Memperbarui PDF melalui aplikasi', 'cues' => ['Periksa role, versi, tanggal, dan file aktif pada kartu yang dipilih.', 'Isi versi baru serta pilih PDF maksimal 20 MB.', 'Gunakan Ganti/Terbitkan modul, lalu unduh versi aktif untuk memeriksa hasilnya.']],
            ];
        }
        $chapters = [];
        foreach (array_merge($main, $cases) as $slug) {
            $flow = $flows->get($slug);
            if (! $flow) {
                throw new \LogicException('Alur PDF tidak ditemukan: '.$slug);
            }
            if ($flow['mode'] !== 'duty') {
                throw new \LogicException('Alur PDF bukan kewenangan role '.$role.': '.$slug);
            }
            if (in_array($role, ['am', 'korwil', 'direktur', 'staff', 'superadmin'], true)) {
                $flow = $this->scopeFlow($flow, $role);
            }
            // Cases reuse the complete setup flow; keep their specific choices, data, and outcome.
            if (in_array($slug, ['tugas-sekali', 'tugas-harian', 'tugas-kumulatif', 'tugas-diisi-atasan'], true)) {
                $flow['before'] = ['Ikuti langkah Membuat dan membagikan tugas; gunakan pilihan khusus berikut.'];
                $flow['steps'] = [$flow['steps'][1], $flow['steps'][5]];
                $flow['outcomes'] = [];
                $flow['problems'] = [];
            } elseif (in_array($slug, $cases, true) && $flow['group'] === 'hasil') {
                $flow['before'] = ['Ikuti alur Menyiapkan indikator Hasil dan Mengisi target dan nilai. Gunakan bulan, divisi, dan penerima yang sama.'];
                $flow['steps'] = array_values(array_filter($flow['steps'], fn ($step) => ! in_array($step['title'], ['Pilih template dan periode', 'Unduh template Target & Nilai'], true)));
                foreach ($flow['steps'] as &$step) {
                    if ($step['title'] === 'Atur indikator dan metode') {
                        $step['action'] = 'Gunakan indikator dan masukkan dalam penilaian KPI. Bagi bobot sesuai porsi Hasil, kemudian pilih pengaturan berikut.';
                    }
                    if ($step['title'] === 'Isi lalu unggah') {
                        $step['action'] = 'Unduh template Target & Nilai yang sesuai, isi contoh berikut pada penerima yang benar, lalu unggah dan periksa hasil impor.';
                        $step['conditions'] = [];
                    }
                }
                unset($step);
                $flow['outcomes'] = [];
                $flow['problems'] = [];
            }
            foreach ($flow['steps'] as &$step) {
                if ($step['menu']) {
                    $step['menu'] = implode(' / ', array_unique(array_column($step['links'], 'label'))) ?: str_replace('-', ' ', $step['menu']);
                }
            }
            unset($step);
            $extraImages = [];
            if ($slug === 'isi-entry' && in_array($role, ['fo', 'am', 'korwil', 'staff'], true)) {
                $extraImages[] = ['file' => $role.'-task-board', 'title' => 'Tugas sekarang dan mendatang', 'cues' => [
                    'Perlu Dikerjakan: isian yang belum dilaporkan saat ini. Diisi atasan berarti Anda menunggu pengisian atasan.',
                    'Akan Datang: jadwal terdekat, belum dapat diisi. Sekali baru hanya diisi pada Tanggal Tugas.',
                    'Tugas Saya untuk pengerjaan. Navigasi bulan hanya mengubah Tugas Tambahan; Lihat Riwayat Tugas membuka tab Riwayat di KPI Saya.',
                ]];
            }
            if ($slug === 'isi-entry' && in_array($role, ['fo', 'am', 'korwil', 'staff'], true)) {
                $extraImages[] = ['file' => $role.'-task-history', 'title' => 'Membaca status dan rincian laporan', 'cues' => [
                    'Laporan langsung masuk KPI Saya → tab Riwayat Tugas pada bulan terkait, meski periode belum selesai. Statusnya Menunggu keputusan, Diterima, atau Tidak diterima; baca alasan serta lampirannya.',
                    'Buka Detail Harian untuk status per tanggal. Terlewat berarti jadwal lampau tanpa laporan. Hari ini dan jadwal mendatang tidak ditandai Terlewat.',
                    'Ubah Isian hanya tersedia pada hari pengisian yang sama selama belum diputuskan dan jadwal masih memungkinkan. Isian final atau dibekukan hanya dapat dilihat.',
                ]];
            }
            if ($slug === 'membuat-tugas') {
                $extraImages[] = ['file' => 'create-task-period', 'title' => 'Bulan KPI dan jadwal tugas baru', 'cues' => [
                    'Bulan KPI dimulai dari bulan berjalan dan dapat diganti. Semua tanggal tugas baru berada di bulan pilihan.',
                    'Sekali memakai satu Tanggal Tugas. Harian dan Kumulatif menampilkan tanggal mulai serta selesai, paling lambat akhir bulan.',
                    'Contoh Sekali 20 November: pengisian pada tanggal 20; keputusan atasan boleh kemudian. Untuk rapat tanggal lain, buat tugas Sekali terpisah. Mengganti bulan menghapus tanggal yang tidak sesuai.',
                ]];
            }
            $chapters[] = ['flow' => $flow, 'appendix' => in_array($slug, $cases, true), 'image' => $images[$slug] ?? null, 'extraImages' => $extraImages];
        }
        $references = [];
        if (in_array($role, ['kadiv', 'superadmin'], true)) {
            $topics = (new SystemGuide)->topics();
            foreach (['setting-tugas', 'metode-hasil', 'sumber-data'] as $slug) {
                $references[] = $topics[$slug];
            }
        }

        return ['role' => $role, 'label' => GuideModuleRoles::LABELS[$role], 'version' => $version,
            'date' => now()->format('d/m/Y'), 'chapters' => $chapters, 'references' => $references];
    }

    private function scopeFlow(array $flow, string $role): array
    {
        $slug = $flow['slug'];
        if ($role === 'staff') {
            if ($slug === 'laporan-harian') {
                $flow['steps'][3]['action'] = 'Data dapat dipakai oleh indikator Hasil sesuai penggabungannya. Mengisi Tugas Saya tidak otomatis mengisi laporan harian ini.';
                $flow['outcomes'] = ['Laporan harian pribadi tersimpan terpisah dari Tugas Saya.'];
            }
            if ($slug === 'kpi-tim') {
                $flow['title'] = 'Melihat rincian KPI sesuai akses';
                $flow['steps'][3]['action'] = 'Lengkapi isian atau laporan yang menjadi tanggung jawab Anda. Koordinasikan keputusan tugas, pengaturan bobot, serta koreksi kepada Kadiv/pengelola.';
            }
            if ($slug === 'rekonsiliasi') {
                $flow['steps'][2]['title'] = 'Telusuri bagian yang belum lengkap';
                $flow['steps'][2]['action'] = 'Periksa isian dan laporan pribadi yang perlu dilengkapi. Minta Kadiv/pengelola memeriksa komposisi, bobot, target/batas, nilai Hasil, pembanding, dan keputusan yang masih tertunda.';
                $flow['steps'][3]['action'] = 'Baca status bulan dan ekspor sesuai akses bila tersedia. Finalisasi serta pembukaan bulan final ditangani Superadmin.';
            }
            if ($slug === 'data-resmi') {
                $flow['title'] = 'Membaca rekonsiliasi Data Resmi';
                $flow['summary'] = 'Baca perbandingan laporan dan data resmi sesuai cakupan yang tersedia.';
                $flow['steps'][0]['action'] = 'Buka Rekonsiliasi pada kelompok Data Resmi. Pilih periode dan filter sesuai akses.';
                $flow['steps'][1]['title'] = 'Periksa angka dan selisih';
                $flow['steps'][1]['action'] = 'Cocokkan laporan dengan data resmi yang ditampilkan. Staff membaca rekonsiliasi; unggahan Data Resmi dilakukan Kadiv/Superadmin.';
                $flow['steps'][2]['action'] = 'Jika ada selisih, sampaikan periode dan rincian sumber kepada pengelola. Untuk nilai KPI gabungan, gunakan Rekonsiliasi KPI Tugas & Hasil.';
                $flow['problems'] = [['condition' => 'Data tidak terlihat atau ada selisih', 'action' => 'Periksa periode, filter, dan cakupan akses. Sampaikan rincian kepada Kadiv/pengelola Data Resmi.']];
            }

            return $flow;
        }
        if ($role === 'superadmin') {
            if ($slug === 'atur-bobot') {
                $flow['before'][0] = 'Superadmin dapat mendampingi bobot/target personal sesuai penerima, divisi, dan periode. Periksa identitas serta anggaran sebelum mengubahnya.';
            }
            if (in_array($slug, ['penilaian-tugas', 'isi-atasan'], true)) {
                $flow['before'][2] = 'Superadmin menggunakan tindakan sesuai akses administratif dan tidak menilai diri sendiri. Periksa pengisi, pemilik, serta jejak keputusan.';
            }
            if ($slug === 'indikator-hasil') {
                $flow['before'][1] = 'Superadmin dapat mendampingi pengaturan sesuai subjek: Template per Role untuk FO/AM/Korwil dan Template per Orang untuk Staff/Kadiv. Periksa divisi dan bulan.';
            }
            if ($slug === 'isi-entry' && in_array($role, ['fo', 'am', 'korwil', 'staff'], true)) {
                $extraImages[] = ['file' => $role.'-task-history', 'title' => 'Membaca status dan rincian laporan', 'cues' => [
                    'Laporan langsung masuk KPI Saya → tab Riwayat Tugas pada bulan terkait, meski periode belum selesai. Statusnya Menunggu keputusan, Diterima, atau Tidak diterima; baca alasan serta lampirannya.',
                    'Buka Detail Harian untuk status per tanggal. Terlewat berarti jadwal lampau tanpa laporan. Hari ini dan jadwal mendatang tidak ditandai Terlewat.',
                    'Ubah Isian hanya tersedia pada hari pengisian yang sama selama belum diputuskan dan jadwal masih memungkinkan. Isian final atau dibekukan hanya dapat dilihat.',
                ]];
            }
            if ($slug === 'membuat-tugas') {
                $flow['before'][1] = 'Superadmin memilih divisi, periode, pengisi, dan penerima sesuai kebutuhan pendampingan. Periksa pilihan massal sebelum menyimpan.';
            }
            if ($slug === 'validasi-fo') {
                $flow['steps'][2]['action'] = 'Gunakan tindakan pemeriksaan atau keputusan final yang tersedia sesuai status laporan. Pilih tindakan yang dilakukan dan catatan yang jelas. Bedakan pemeriksaan AM dengan keputusan akhir Laporan FO; alur ini berbeda dari Tugas KPI.';
            }

            return $flow;
        }
        $scope = match ($role) {
            'am' => 'AM mengisi/menilai Tugas KPI FO pada cabang yang dikelola, bukan tugas AM lain atau dirinya sendiri.',
            'korwil' => 'Korwil mengisi/menilai Tugas KPI AM pada cabang yang dikelola. Role manager + Korwil mengikuti jalur Korwil, bukan jalur penilai tugas FO.',
            default => 'Direktur mengisi/menilai Tugas KPI Kadiv/Korwil sesuai kewenangan; tidak menilai diri sendiri.',
        };
        if (in_array($slug, ['penilaian-tugas', 'isi-atasan'], true)) {
            $flow['before'][2] = $scope;
        }
        if ($slug === 'validasi-fo') {
            $flow['steps'][2]['action'] = $role === 'am'
                ? 'Pilih Sudah Dicek, Lanjutkan untuk meneruskan ke Korwil, atau Tolak Langsung jika laporan belum sesuai. Pilih tindakan yang dilakukan dan isi catatan yang membantu FO memperbaiki laporan, lalu simpan hasil cek.'
                : 'Pilih Setuju atau Tolak sebagai keputusan akhir. Pilih tindakan yang dilakukan dan isi catatan yang jelas, lalu simpan keputusan. Korwil juga dapat memutuskan langsung sesuai akses tanpa menunggu cek AM.';
        }
        if ($role === 'direktur') {
            if ($slug === 'komposisi') {
                $flow['before'] = ['Pilih bulan dan Kadiv aktif yang akan dinilai. Komposisi Direktur mengatur Kadiv, bukan FO/AM/Staff.'];
                $flow['steps'][0]['action'] = 'Buka Komposisi KPI, pilih jabatan Kadiv, lalu pilih orang yang dinilai. Divisi mengikuti Kadiv yang dipilih.';
                $flow['steps'][1]['action'] = 'Komposisi Kadiv memakai total 100% pada divisinya sendiri, tanpa dibagi empat.';
                $flow['steps'][2]['action'] = 'Isi Tugas 40%, sehingga Hasil otomatis 60%. Angka tersebut menjadi porsi dalam divisi Kadiv.';
            }
            if ($slug === 'indikator-hasil') {
                $flow['before'] = ['Siapkan komposisi Kadiv pada bulan yang sama; contoh Tugas 40% dan Hasil 60%.'];
                $flow['steps'][1]['action'] = 'Buka Template per Orang, pilih jenis Kadiv, nama Kadiv, dan bulan. Periksa divisi yang mengikuti Kadiv tersebut.';
                $flow['steps'][1]['menu'] = null;
                $flow['steps'][1]['links'] = [];
            }
            if ($slug === 'isi-entry' && in_array($role, ['fo', 'am', 'korwil', 'staff'], true)) {
                $extraImages[] = ['file' => $role.'-task-history', 'title' => 'Membaca status dan rincian laporan', 'cues' => [
                    'Laporan langsung masuk KPI Saya → tab Riwayat Tugas pada bulan terkait, meski periode belum selesai. Statusnya Menunggu keputusan, Diterima, atau Tidak diterima; baca alasan serta lampirannya.',
                    'Buka Detail Harian untuk status per tanggal. Terlewat berarti jadwal lampau tanpa laporan. Hari ini dan jadwal mendatang tidak ditandai Terlewat.',
                    'Ubah Isian hanya tersedia pada hari pengisian yang sama selama belum diputuskan dan jadwal masih memungkinkan. Isian final atau dibekukan hanya dapat dilihat.',
                ]];
            }
            if ($slug === 'membuat-tugas') {
                $flow['before'] = ['Siapkan bulan, divisi, dan komposisi penerima.', 'Direktur menugaskan Kadiv/Korwil sesuai cakupan akses; periksa daftar akhir sebelum menyimpan.'];
            }
            if ($slug === 'tugas-diisi-atasan') {
                $flow['summary'] = 'Contoh pemeriksaan pekerjaan Kadiv yang langsung diisi Direktur.';
                $flow['steps'][5]['action'] = 'Direktur memilih Terima/Tidak terima per Kadiv. Kiriman langsung final dan riwayat tetap milik Kadiv.';
            }
            if ($slug === 'target-upload') {
                $flow['steps'][0]['action'] = 'Buka Target & Nilai per Orang, pilih jenis Kadiv, nama Kadiv, dan bulan yang sama dengan template aktif.';
                $flow['steps'][0]['menu'] = null;
            }
        }

        return $flow;
    }

    public function build(string $role, string $version, string $directory): array
    {
        $data = $this->data($role, $version);
        File::ensureDirectoryExists($directory);
        $html = view('guide-modules.pdf.document', $data)->render();
        $options = new Options(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'chroot' => base_path(), 'isPhpEnabled' => false]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $label = $data['label'];
        $pdf->getCanvas()->page_script(function ($number, $count, $canvas, $fonts) use ($label, $version) {
            $font = $fonts->getFont('DejaVu Sans', 'normal');
            $canvas->text(46, 807, 'INTIRA | Modul '.$label.' | v'.$version, $font, 8, [.35, .42, .46]);
            $canvas->text(475, 807, $number.' / '.$count, $font, 8, [.35, .42, .46]);
        });
        $stem = 'Modul_Pengguna_'.$label.'_v'.$version;
        $path = $directory.DIRECTORY_SEPARATOR.$stem.'.pdf';
        file_put_contents($path, $pdf->output());
        file_put_contents($directory.DIRECTORY_SEPARATOR.$stem.'.html', $html);

        return ['path' => $path, 'pages' => $pdf->getCanvas()->get_page_count(), 'bytes' => filesize($path)];
    }

    public static function image(string $relative): string
    {
        $path = base_path($relative);
        if (! is_file($path)) {
            throw new \RuntimeException('Gambar panduan belum tersedia: '.$relative);
        }

        return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
    }
}
