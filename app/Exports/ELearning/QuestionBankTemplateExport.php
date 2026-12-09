<?php

namespace App\Exports\ELearning;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class QuestionBankTemplateExport implements FromArray, ShouldAutoSize, WithDrawings, WithEvents, WithHeadings
{
    public const HEADINGS = [
        'tipe_tes',
        'tipe_soal',
        'pertanyaan',
        'poin',
        'opsi_a',
        'opsi_b',
        'opsi_c',
        'opsi_d',
        'jawaban_benar',
        'panduan_penilaian',
    ];

    public function headings(): array
    {
        return self::HEADINGS;
    }

    public function array(): array
    {
        return [
            [
                'post_test',
                'multiple_choice',
                'Contoh PG: Apa langkah pertama saat menerima berkas nasabah di loket?',
                10,
                'Memeriksa kelengkapan dan keabsahan identitas sesuai SOP',
                'Langsung menyetujui tanpa pemeriksaan',
                'Menunda pencatatan hingga akhir bulan',
                'Menyerahkan berkas ke pihak luar',
                'A',
                '',
            ],
            [
                'post_test',
                'essay',
                'Contoh Esai: Jelaskan prosedur penanganan selisih dokumen harian di cabang.',
                20,
                '',
                '',
                '',
                '',
                '',
                'Nilai penuh jika menjelaskan verifikasi ulang, pencatatan kronologi, dan eskalasi ke atasan.',
            ],
            [
                'post_test',
                'file_upload',
                'Contoh Upload File: Unggah formulir checklist pemeriksaan harian (PDF/JPG/PNG, maks 5 MB).',
                30,
                '',
                '',
                '',
                '',
                '',
                'Pastikan lampiran terbaca jelas serta mencantumkan tanggal dan tanda tangan.',
            ],
        ];
    }

    public function drawings(): array
    {
        $path = public_path('assets/logo-kspps.png');
        if (! is_file($path)) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setName('KSPP Syariah Intira');
        $drawing->setDescription('KSPP Syariah Intira — Inovasi Pasti Nusantara');
        $drawing->setPath($path);
        $drawing->setHeight(42);
        $drawing->setCoordinates('L1');

        return [$drawing];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->setCellValue('L4', 'KSPP Syariah Intira');
            $sheet->setCellValue('L5', 'Inovasi Pasti Nusantara');
            $sheet->getStyle('L4:L5')->getFont()->setBold(true)->getColor()->setRGB('0B6B2E');
            $sheet->getColumnDimension('L')->setWidth(32);
        }];
    }
}
