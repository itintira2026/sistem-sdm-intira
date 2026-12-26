<?php
// app/Exports/DailyReportFoValidationExport.php

namespace App\Exports;

use App\Models\DailyReportFo;
use App\Models\ReportField;
use Illuminate\Contracts\Queue\ShouldQueue;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithProperties;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Illuminate\Support\Carbon;

class DailyReportFoValidationExport implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithStyles,
    WithTitle,
    WithProperties,
    WithChunkReading
{
    private int $rowNumber = 0;
    private $metrikFields;

    public function __construct(
        private string $dateFrom,
        private string $dateTo,
        private ?int $branchId,          // null = semua cabang
        private array $accessibleBranchIds, // security gate
        private string $exportedByName,
    ) {
        $this->metrikFields = ReportField::active()->ordered()
            ->whereHas('category', fn($q) => $q->where('code', 'metrik_bisnis'))
            ->get(['id', 'code', 'name']);
    }

    // -------------------------------------------------------
    // Query — dengan chunk untuk handle data besar
    // -------------------------------------------------------

    public function query()
    {
        $codes = $this->metrikFields->pluck('code')->all();
        return DailyReportFo::query()
            ->whereBetween('tanggal', [$this->dateFrom, $this->dateTo])
            ->whereIn('branch_id', $this->accessibleBranchIds) // security gate
            ->when($this->branchId, fn($q) => $q->where('branch_id', $this->branchId))
            ->with([
                'user:id,name',
                'branch:id,name',
                'validation.manager:id,name',
                'validation.actions:id,name',
                'details' => function ($q) use ($codes) {
                    $q->whereHas('field', function ($q) use ($codes) {
                        $q->whereIn('code', $codes);
                    })->with('field:id,code');
                },
            ])
            ->orderBy('tanggal', 'asc')
            ->orderBy('branch_id', 'asc')
            ->orderBy('uploaded_at', 'asc');
    }

    public function chunkSize(): int
    {
        return 200;
    }

    // -------------------------------------------------------
    // Headings
    // -------------------------------------------------------

    public function headings(): array
    {
        $metrik = $this->metrikFields->map(function ($f) {
            $cfg = config("daily_report_fo.metric_display.{$f->code}", []);
            $label = $cfg['label'] ?? $f->name;

            return ($cfg['format'] ?? 'number') === 'rupiah' ? "{$label} (Rp)" : $label;
        })->all();

        return array_merge(
            ['No', 'Nama FO', 'Cabang', 'Tanggal', 'Shift', 'Slot', 'Upload At'],
            $metrik,
            ['Status Validasi', 'Divalidasi Oleh', 'Tindakan', 'Catatan']
        );
    }

    // -------------------------------------------------------
    // Mapping per row
    // -------------------------------------------------------

    public function map($report): array
    {
        $this->rowNumber++;

        $details  = $report->details->keyBy(fn($d) => $d->field->code);

        $statusLabel = match ($report->validation_status) {
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'checked'  => 'Dicek (menunggu Korwil)',
            default    => 'Pending',
        };

        $tindakan = $report->validation
            ? $report->validation->actions->pluck('name')->join(', ')
            : '-';

        $metrikValues = $this->metrikFields
            ->map(fn($f) => $details->get($f->code)?->value_number ?? 0)
            ->all();

        return array_merge(
            [
                $this->rowNumber,
                $report->user->name ?? '-',
                $report->branch->name ?? '-',
                Carbon::parse($report->tanggal)->format('d/m/Y'),
                ucfirst($report->shift),
                $report->slot,
                Carbon::parse($report->uploaded_at)->format('H:i:s'),
            ],
            $metrikValues,
            [
                $statusLabel,
                $report->validation?->manager?->name ?? '-',
                $tindakan,
                $report->validation?->catatan ?? '-',
            ]
        );
    }

    // -------------------------------------------------------
    // Styling
    // -------------------------------------------------------

    public function styles(Worksheet $sheet): array
    {
        return [
            // Header row — bold + background abu
            1 => [
                'font' => [
                    'bold' => true,
                    'size' => 11,
                ],
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3F4F6'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }

    // -------------------------------------------------------
    // Sheet title
    // -------------------------------------------------------

    public function title(): string
    {
        return 'Validasi Laporan FO';
    }

    // -------------------------------------------------------
    // File properties
    // -------------------------------------------------------

    public function properties(): array
    {
        return [
            'creator'     => $this->exportedByName,
            'title'       => 'Export Validasi Laporan FO',
            'description' => "Range: {$this->dateFrom} s/d {$this->dateTo}",
            'created'     => now()->format('Y-m-d H:i:s'),
        ];
    }
}
