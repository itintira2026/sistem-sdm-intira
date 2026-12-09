<?php

namespace App\Exports\ELearning;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class MonitoringReportExcelExport implements FromArray, ShouldAutoSize, WithCustomStartCell, WithDrawings, WithEvents, WithHeadings
{
    public function __construct(private readonly Collection $assignments) {}

    public function startCell(): string
    {
        return 'A5';
    }

    public function headings(): array
    {
        return ['Peserta', 'Role', 'Cabang', 'Materi / Course', 'Status', 'Penugasan', 'Versi', 'Pre-Test', 'Skor PG', 'Skor Esai', 'Nilai Akhir', 'Tenggat', 'Selesai'];
    }

    public function array(): array
    {
        return $this->assignments->map(fn ($assignment): array => array_map($this->spreadsheetSafe(...), [
                $assignment->user?->name ?: $assignment->participant_name_snapshot,
                $assignment->user?->getRoleNames()->first() ?: $assignment->participant_role_snapshot,
                $assignment->participant_branch_snapshot ?: $assignment->assignedBranch?->name ?: '-',
                $assignment->assignable?->title ?: $assignment->parent?->assignable?->title ?: '-',
                strtoupper(str_replace('_', ' ', $assignment->status)),
                $assignment->assignment_sequence,
                $assignment->module_version,
                $assignment->pre_test_score,
                $assignment->pg_score,
                $assignment->essay_score,
                $assignment->final_score,
                $assignment->due_date?->format('Y-m-d H:i:s'),
                $assignment->completed_at?->format('Y-m-d H:i:s'),
            ]))->all();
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
        $drawing->setHeight(48);
        $drawing->setCoordinates('A1');

        return [$drawing];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->mergeCells('C1:M1');
            $sheet->mergeCells('C2:M2');
            $sheet->setCellValue('C1', 'KSPP Syariah Intira');
            $sheet->setCellValue('C2', 'Inovasi Pasti Nusantara');
            $sheet->getStyle('C1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('0B6B2E');
            $sheet->getStyle('C2')->getFont()->setSize(11)->getColor()->setRGB('6A6A5C');
            $sheet->getStyle('A5:M5')->getFont()->setBold(true)->getColor()->setRGB('0B6B2E');
            $sheet->getRowDimension(1)->setRowHeight(24);
            $sheet->getRowDimension(2)->setRowHeight(20);
        }];
    }

    private function spreadsheetSafe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
