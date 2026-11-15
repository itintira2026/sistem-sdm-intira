<?php

namespace Tests\Unit;

use App\Support\GuidePdfDocument;
use Tests\TestCase;

class GuidePdfDocumentTest extends TestCase
{
    public function test_staff_pdf_has_personal_work_and_read_only_official_reconciliation(): void
    {
        $data = (new GuidePdfDocument)->data('staff', '1.0');
        $html = view('guide-modules.pdf.document', $data)->render();
        foreach (['isi-entry', 'laporan-harian', 'kpi-saya', 'kpi-tim', 'rekonsiliasi', 'data-resmi', 'tugas-tambahan'] as $slug) {
            $this->assertStringContainsString('id="'.$slug.'"', $html);
        }
        foreach (['Menunggu Kadiv', 'tanpa dibagi empat', '86%', 'Staff membaca rekonsiliasi', 'Koreksi hanya pada hari pengisian yang sama'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['membuat-tugas', 'indikator-hasil', 'penilaian-tugas', 'isi-atasan', 'finalisasi', 'admin-modul-panduan'] as $slug) {
            $this->assertStringNotContainsString('id="'.$slug.'"', $html);
        }
        $this->assertCount(3, array_filter(array_column($data['chapters'], 'image')));
        $this->assertStringNotContainsString('penilaian bawahan', $html);
        $this->assertStringNotContainsString('@endif', $html);
    }

    public function test_superadmin_pdf_covers_kpi_lifecycle_and_shared_admin_guide_entries(): void
    {
        $data = (new GuidePdfDocument)->data('superadmin', '1.0');
        $html = view('guide-modules.pdf.document', $data)->render();
        foreach (['admin-persiapan', 'admin-role-kpi', 'set-hari-kerja', 'komposisi', 'membuat-tugas', 'atur-bobot', 'indikator-hasil', 'target-upload', 'data-resmi', 'penilaian-tugas', 'isi-atasan', 'validasi-fo', 'rekonsiliasi', 'admin-koreksi-data', 'finalisasi', 'admin-kelola-lampiran', 'admin-modul-panduan'] as $slug) {
            $this->assertStringContainsString('id="'.$slug.'"', $html);
        }
        foreach (['tanggal 15 hanya persiapan', '1/1 = 100%', 'hari ini sudah masuk', 'Hanya bulan yang sudah lewat', 'filter role bukan batas tindakan finalisasi', 'FO, AM, Korwil, Staff, dan Kadiv', 'alasan wajib', '20 MB', 'tanpa deploy', 'PDF sebelumnya tetap tersedia'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('id="payroll"', $html);
        $this->assertStringNotContainsString('id="presensi"', $html);
        $this->assertStringNotContainsString('@endif', $html);
        $staffFlows = array_column((new \App\Support\SystemGuide)->forRoles(['staff'])['sections'], 'slug');
        $this->assertNotContains('admin-persiapan', $staffFlows);
        $this->assertNotContains('admin-modul-panduan', $staffFlows);
        $this->assertCount(6, array_filter(array_column($data['chapters'], 'image')));
    }

    public function test_fo_pdf_distinguishes_task_decisions_from_report_resubmissions(): void
    {
        $html = view('guide-modules.pdf.document', (new GuidePdfDocument)->data('fo', '1.0'))->render();
        $this->assertStringContainsString('Koreksi hanya pada hari pengisian yang sama', $html);
        $this->assertStringContainsString('Tugas Tidak diterima tidak dikirim ulang', $html);
        $this->assertStringContainsString('72 jam', $html);
        $this->assertStringContainsString('Korwil memutuskan', $html);
        $this->assertStringContainsString('href="#isi-entry"', $html);
        $this->assertStringNotContainsString('Menu: isi-entry', $html);
        $this->assertStringNotContainsString('@endif', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
    }

    public function test_kadiv_pdf_preserves_settings_cases_and_division_conversion_example(): void
    {
        $document = (new GuidePdfDocument)->data('kadiv', '1.0');
        $html = view('guide-modules.pdf.document', $document)->render();
        foreach (['hasil-rasio', 'hasil-realisasi', 'batas-tetap', 'batas-upload', 'batas-pembanding', 'hasil-lulus-gagal', 'hasil-laporan', 'hasil-otomatis', 'hasil-gabungan', 'tugas-kumulatif', 'tugas-diisi-atasan'] as $slug) {
            $this->assertStringContainsString('id="'.$slug.'"', $html);
            $this->assertStringContainsString('href="#'.$slug.'"', $html);
        }
        foreach (['24 + 16 = 40', '36 + 24 = 60', '21,5 poin', 'tanpa pembagian empat', 'pengeluaran_ambang', 'pengeluaran_nilai', 'pendapatan_nilai', '10 (berarti 10%)', 'Nilai terakhir', 'Aktifkan', 'belum didukung'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Menu: indikator-hasil', $html);
        $this->assertStringNotContainsString('@endif', $html);
    }

    public function test_am_module_covers_fo_tasks_without_granting_kpi_setup_or_final_report_approval(): void
    {
        $data = (new GuidePdfDocument)->data('am', '1.0');
        $html = view('guide-modules.pdf.document', $data)->render();
        $this->assertSame('AM', $data['label']);
        foreach (['penilaian-tugas', 'isi-atasan', 'validasi-fo', 'laporan-harian', 'isi-entry', 'kpi-saya', 'kpi-tim', 'rekonsiliasi', 'tugas-tambahan'] as $slug) {
            $this->assertStringContainsString('id="'.$slug.'"', $html);
        }
        foreach (['Tugas KPI FO pada cabang', 'Tugas KPI tidak memakai tahap checked', 'Sudah Dicek, Lanjutkan', 'Tolak Langsung', '72 jam', 'menunggu Korwil', 'laporan pribadi'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['komposisi', 'membuat-tugas', 'indikator-hasil'] as $slug) {
            $this->assertStringNotContainsString('id="'.$slug.'"', $html);
        }
        $this->assertStringNotContainsString('@endif', $html);
        $this->assertCount(4, array_filter(array_column($data['chapters'], 'image')));
    }

    public function test_korwil_module_uses_am_task_scope_and_final_fo_report_decisions(): void
    {
        $data = (new GuidePdfDocument)->data('korwil', '1.0');
        $html = view('guide-modules.pdf.document', $data)->render();
        $this->assertSame('Korwil', $data['label']);
        foreach (['Tugas KPI AM pada cabang', 'Role manager + Korwil mengikuti jalur Korwil', 'bukan jalur penilai tugas FO', 'Setuju atau Tolak sebagai keputusan akhir', 'tanpa menunggu cek AM', 'Kadiv divisi tugas', '72 jam'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('id="membuat-tugas"', $html);
        $this->assertStringNotContainsString('id="komposisi"', $html);
        $this->assertStringNotContainsString('@endif', $html);
    }

    public function test_director_module_focuses_on_kadiv_setup_and_excludes_unavailable_result_methods(): void
    {
        $data = (new GuidePdfDocument)->data('direktur', '1.0');
        $html = view('guide-modules.pdf.document', $data)->render();
        foreach (['Direktur Utama', 'Direktur Bisnis', 'Direktur Operasional', 'Komposisi Direktur hanya mengatur Kadiv', 'Template per Orang', 'Target &amp; Nilai per Orang', 'tanpa dibagi empat', 'Direktur menugaskan Kadiv/Korwil', 'set-hari-kerja', 'pengeluaran_nilai'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['hasil-realisasi', 'hasil-gabungan', 'atur-bobot', 'validasi-fo', 'laporan-harian'] as $slug) {
            $this->assertStringNotContainsString('id="'.$slug.'"', $html);
        }
        $this->assertStringNotContainsString('AM mengisi Terima/Tidak terima per FO', $html);
        $this->assertStringNotContainsString('@endif',$html);
    }
}
