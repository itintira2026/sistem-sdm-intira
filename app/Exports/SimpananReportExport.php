<?php

namespace App\Exports;

use App\Models\SimpananAccount;
use App\Services\SimpananService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SimpananReportExport implements WithMultipleSheets
{
    public function __construct(
        protected ?string $status = null,
        protected ?string $wilayah = null,
        protected ?string $search = null
    ) {}

    public function sheets(): array
    {
        return [
            new SimpananRingkasanSheet($this->status, $this->wilayah, $this->search),
            new SimpananSaldoSheet($this->status, $this->wilayah, $this->search),
        ];
    }
}

class SimpananRingkasanSheet implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        protected ?string $status = null,
        protected ?string $wilayah = null,
        protected ?string $search = null
    ) {}

    public function title(): string
    {
        return 'RINGKASAN';
    }

    public function headings(): array
    {
        return [
            'Periode Status',
            'Aktivitas Acuan',
            'Total Saldo',
            'Simpanan Pokok',
            'Simpanan Wajib',
            'Simpanan Sukarela',
            'Total Penarikan',
            'Karyawan Aktif',
            'Karyawan Non Aktif',
        ];
    }

    public function collection(): Collection
    {
        $summary = app(SimpananService::class)->getSummary($this->status, $this->wilayah, $this->search);

        return collect([[
            $summary['periode_status'],
            $summary['aktivitas_acuan'],
            $summary['total_saldo'],
            $summary['simpanan_pokok'],
            $summary['simpanan_wajib'],
            $summary['simpanan_sukarela'],
            $summary['total_penarikan'],
            $summary['karyawan_aktif'],
            $summary['karyawan_non_aktif'],
        ]]);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '0F766E'],
                ],
            ],
        ];
    }
}

class SimpananSaldoSheet implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    public function __construct(
        protected ?string $status = null,
        protected ?string $wilayah = null,
        protected ?string $search = null
    ) {}

    public function title(): string
    {
        return 'SALDO KARYAWAN';
    }

    public function headings(): array
    {
        return [
            'ID Karyawan',
            'NIK',
            'Nama',
            'Wilayah',
            'No. Rekening',
            'Status',
            'Simpanan Pokok',
            'Simpanan Wajib',
            'Simpanan Sukarela',
            'Total Penarikan',
            'Total Saldo',
        ];
    }

    public function collection(): Collection
    {
        $query = SimpananAccount::query()
            ->with('karyawan')
            ->join('karyawans', 'karyawans.id', '=', 'simpanan_accounts.karyawan_id')
            ->select('simpanan_accounts.*')
            ->orderBy('karyawans.nama');

        if ($this->status) {
            $query->where('karyawans.status', $this->status);
        }

        if ($this->wilayah) {
            $query->where('karyawans.wilayah', $this->wilayah);
        }

        if ($this->search) {
            $s = $this->search;
            $query->where(function ($q) use ($s) {
                $q->where('karyawans.nama', 'like', "%{$s}%")
                    ->orWhere('karyawans.kode_karyawan', 'like', "%{$s}%")
                    ->orWhere('karyawans.nik', 'like', "%{$s}%")
                    ->orWhere('karyawans.no_rekening', 'like', "%{$s}%");
            });
        }

        return $query->get()->map(fn (SimpananAccount $acc) => [
            $acc->kode_karyawan,
            (string) ($acc->nik ?? ''),
            $acc->nama,
            $acc->wilayah ?? '',
            (string) ($acc->no_rekening ?? ''),
            $acc->status,
            (float) $acc->saldo_pokok,
            (float) $acc->saldo_wajib,
            (float) $acc->saldo_sukarela,
            (float) $acc->total_penarikan,
            (float) $acc->total_saldo,
        ]);
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '0F766E'],
                ],
            ],
        ];
    }
}
